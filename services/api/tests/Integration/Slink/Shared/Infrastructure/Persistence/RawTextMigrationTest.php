<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Shared\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Version;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20260119134454;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261223163639;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261223195847;
use Tests\Integration\Http\HttpTestCase;

final class RawTextMigrationTest extends HttpTestCase {
  private const string TYPED = 'Don\'t <b>"x"</b> & &lt;';
  private const string ESCAPED = 'Don&apos;t &lt;b&gt;&quot;x&quot;&lt;/b&gt; &amp; &amp;lt;';
  private const string BEFORE = '2026-01-20 10:00:00';

  private Connection $connection;

  protected function setUp(): void {
    parent::setUp();

    static::getContainer()->get(EntityManagerInterface::class);
    $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
  }

  #[Test]
  public function everyColumnIsDecodedOnceAndEscapedAgainOnTheWayDown(): void {
    $this->migrate(Version20261223163639::class);
    $this->seedUser('owner', self::ESCAPED, self::ESCAPED);
    $this->seedImage(self::ESCAPED);
    $this->connection->update('image', ['alt' => self::ESCAPED], ['uuid' => 'image']);
    $this->seedComment(self::ESCAPED);

    $this->migrate(Version20261223195847::class);
    self::assertSame(\array_fill(0, 5, self::TYPED), $this->texts());

    $this->migrate(Version20261223163639::class);
    self::assertSame(\array_fill(0, 5, self::ESCAPED), $this->texts());
  }

  #[Test]
  public function usernamesThatPassThroughEachOtherStayUnique(): void {
    $this->migrate(Version20261223163639::class);
    $this->seedUser('deeper', 'a&amp;amp;b', 'deeper');
    $this->seedUser('deep', 'a&amp;b', 'deep');
    $this->seedUser('empty', null, null);
    $stored = $this->usernames();

    $this->migrate(Version20261223195847::class);
    self::assertSame(['deep' => 'a&b', 'deeper' => 'a&amp;b', 'empty' => null], $this->usernames());

    $this->migrate(Version20261223163639::class);
    self::assertSame($stored, $this->usernames());

    $this->expectException(UniqueConstraintViolationException::class);
    $this->seedUser('rival', 'a&amp;b', 'rival');
  }

  #[Test]
  #[TestWith(['2026-05-10 10:00:00'])]
  #[TestWith(['2026-12-10 10:00:00'])]
  public function collectionsAreLeftToTheDataMigration(string $writtenAt): void {
    $this->migrate(Version20261223163639::class);
    $this->seedUser('owner', 'owner', 'owner');
    $this->seedCollection('escaped', self::ESCAPED, $writtenAt);
    $this->seedCollection('raw', self::TYPED, $writtenAt);
    $stored = $this->collections();

    $this->migrate(Version20261223195847::class);
    self::assertSame($stored, $this->collections());

    $this->migrate(Version20261223163639::class);
    self::assertSame($stored, $this->collections());
  }

  #[Test]
  public function upgradeFromBeforeJanuaryKeepsTheTypedText(): void {
    $typed = 'Don\'t <b>"x"</b> & y';
    $this->migrate(Version20260119134454::class);
    $this->seedUser('owner', $typed, $typed);
    $this->seedImage($typed);
    $this->seedComment(self::ESCAPED);

    $this->migrate(Version20261223195847::class);

    self::assertSame([$typed, $typed, $typed, '', self::TYPED], $this->texts());
  }

  /**
   * @param class-string $version
   */
  private function migrate(string $version): void {
    $factory = DependencyFactory::fromConnection(
      new ConfigurationArray(['migrations_paths' => [
        'Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations' => \dirname(__DIR__, 6) . '/src/Slink/Shared/Infrastructure/Persistence/Doctrine/Migrations',
      ]]),
      new ExistingConnection($this->connection),
    );
    $factory->getMetadataStorage()->ensureInitialized();
    $plan = $factory->getMigrationPlanCalculator()->getPlanUntilVersion(new Version($version));
    $factory->getMigrator()->migrate($plan, new MigratorConfiguration());
  }

  private function seedUser(string $id, ?string $username, ?string $displayName): void {
    $this->connection->insert('"user"', [
      'uuid' => $id,
      'email' => $id . '@local.test',
      'username' => $username,
      'display_name' => $displayName,
      'password' => 'hash',
      'created_at' => self::BEFORE,
    ]);
  }

  private function seedImage(string $description): void {
    $this->connection->insert('image', [
      'uuid' => 'image',
      'user_id' => 'owner',
      'file_name' => 'image.png',
      'description' => $description,
      'is_public' => 1,
      'created_at' => self::BEFORE,
      'views' => 0,
      'size' => 1,
      'mime_type' => 'image/png',
      'width' => 1,
      'height' => 1,
    ]);
  }

  private function seedComment(string $content): void {
    $this->connection->insert('comment', [
      'uuid' => 'comment',
      'image_id' => 'image',
      'user_id' => 'owner',
      'content' => $content,
      'created_at' => self::BEFORE,
    ]);
  }

  private function seedCollection(string $id, string $text, string $createdAt): void {
    $this->connection->insert('collection', [
      'uuid' => $id,
      'name' => $text,
      'description' => $text,
      'created_at' => $createdAt,
      'user_id' => 'owner',
    ]);
  }

  /**
   * @return list<mixed>
   */
  private function texts(): array {
    return $this->connection->fetchNumeric(
      'SELECT u.username, u.display_name, i.description, i.alt, c.content FROM "user" u, image i, comment c',
    ) ?: [];
  }

  /**
   * @return array<int|string, mixed>
   */
  private function usernames(): array {
    return $this->connection->fetchAllKeyValue('SELECT uuid, username FROM "user" ORDER BY uuid');
  }

  /**
   * @return array<int|string, mixed>
   */
  private function collections(): array {
    return $this->connection->fetchAllAssociativeIndexed('SELECT uuid, name, description FROM collection ORDER BY uuid');
  }
}
