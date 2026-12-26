<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261031113024;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261031161157;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261031202314;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261128000000;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1212')]
final class LegacyBaselineTest extends HttpTestCase {
  use MigratesFromBaseline;

  private const string OWNER = '11111111-1111-4111-8111-111111111111';
  private const string IMAGE = '22222222-2222-4222-8222-222222222222';
  private const string COLLECTION = '33333333-3333-4333-8333-333333333333';
  private const string ORPHAN = '44444444-4444-4444-8444-444444444444';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  #[Test]
  public function legacyRowsSeededAtAReleaseKeepTheirUuidsAtHead(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    self::assertContains('alt', $this->columns($legacy, 'image'));
    foreach (['user', 'image', 'collection'] as $table) {
      self::assertNotContains('version', $this->columns($legacy, $table));
    }
    $this->seed($legacy);

    $head = $this->migrate();

    self::assertSame([], $this->pending());
    self::assertSame(
      [['uuid' => self::IMAGE, 'alt' => 'A legacy alt', 'version' => 1]],
      $head->fetchAllAssociative('SELECT uuid, alt, version FROM image'),
    );
    self::assertSame(
      [['uuid' => self::COLLECTION, 'version' => 1]],
      $head->fetchAllAssociative('SELECT uuid, version FROM collection'),
    );
  }

  #[Test]
  public function theReleaseBaselineLeavesTheDevelopMigrationsPending(): void {
    $this->start(Baseline::release('v1.14.8'));

    $pending = $this->pending();

    self::assertContains(Version20261031113024::class, $pending);
    self::assertContains(Version20261031161157::class, $pending);
    self::assertContains(Version20261031202314::class, $pending);
    self::assertNotContains(Version20261128000000::class, $pending);
  }

  #[Test]
  public function aVersionBaselineRunsEveryMigrationUpToThatVersionOnly(): void {
    $legacy = $this->start(Baseline::version(Version20261031113024::class));

    $pending = $this->pending();

    self::assertNotContains(Version20261031113024::class, $pending);
    self::assertContains(Version20261031161157::class, $pending);
    self::assertContains(Version20261128000000::class, $pending);
    self::assertContains('version', $this->columns($legacy, 'image'));
    self::assertContains('bookmark_count', $this->columns($legacy, 'image'));
    self::assertNotContains('alt', $this->columns($legacy, 'image'));
  }

  #[Test]
  #[Group('sc-2140')]
  public function anOrphanRowCanBeSeededAndIsRemovedAtHead(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    self::assertEquals(0, $legacy->fetchOne('PRAGMA foreign_keys'));

    $legacy->insert('collection_item', [
      'uuid' => self::ORPHAN,
      'collection_id' => self::MISSING,
      'item_id' => self::MISSING,
      'item_type' => 'image',
      'position' => 1,
      'added_at' => '2025-01-01 00:00:00',
    ]);

    self::assertSame([self::ORPHAN], $legacy->fetchFirstColumn('SELECT uuid FROM collection_item'));

    $head = $this->migrate();

    self::assertSame([], $head->fetchFirstColumn('SELECT uuid FROM collection_item'));
  }

  #[Test]
  public function migratingWithoutDataMigrationsLeavesLegacyRowsUnprocessed(): void {
    $this->seed($this->start(Baseline::release('v1.14.8')));

    $head = $this->migrate();

    self::assertEquals(0, $head->fetchOne('SELECT COUNT(*) FROM share'));
  }

  #[Test]
  public function migratingWithDataMigrationsProcessesLegacyRows(): void {
    $this->seed($this->start(Baseline::release('v1.14.8')));

    $head = $this->migrate(data: true);

    self::assertEquals(1, $head->fetchOne('SELECT COUNT(*) FROM share'));
  }

  #[Test]
  public function aLegacyBaselineRunLeavesTheSharedDatabaseUnchanged(): void {
    $url = $_SERVER['DATABASE_URL'];
    self::assertIsString($url);
    $shared = \substr($url, \strlen('sqlite:///'));
    $this->createUser('shared-owner@local.test', 'sharedowner', self::PASSWORD);
    $before = $this->contents($shared);

    $this->seed($this->start(Baseline::release('v1.14.8')));
    $this->migrate(data: true);

    self::assertSame($before, $this->contents($shared));
  }

  #[Test]
  #[Depends('aLegacyBaselineRunLeavesTheSharedDatabaseUnchanged')]
  public function theNextHttpTestSeesTheHeadSchema(): void {
    $application = new Application(static::$kernel ?? static::bootKernel());
    $application->setAutoExit(false);
    $output = new BufferedOutput();

    $status = $application->run(new ArrayInput(['command' => 'doctrine:migrations:up-to-date']), $output);

    self::assertSame(0, $status, $output->fetch());
    $this->createUser('next-owner@local.test', 'nextowner', self::PASSWORD);
    self::assertNotSame('', $this->login('nextowner', self::PASSWORD));
  }

  private function seed(Connection $connection): void {
    $connection->insert('"user"', [
      'uuid' => self::OWNER,
      'email' => 'owner@local.test',
      'username' => 'owner',
      'password' => 'legacy-hash',
      'display_name' => 'owner',
      'created_at' => '2025-01-01 00:00:00',
      'status' => 'active',
    ]);
    $connection->insert('image', [
      'uuid' => self::IMAGE,
      'user_id' => self::OWNER,
      'file_name' => self::IMAGE . '.png',
      'description' => 'legacy',
      'alt' => 'A legacy alt',
      'is_public' => 0,
      'created_at' => '2025-01-01 00:00:00',
      'views' => 0,
      'size' => 100,
      'mime_type' => 'image/png',
      'width' => 10,
      'height' => 10,
    ]);
    $connection->insert('collection', [
      'uuid' => self::COLLECTION,
      'user_id' => self::OWNER,
      'name' => 'Legacy',
      'description' => '',
      'created_at' => '2025-01-01 00:00:00',
    ]);
  }

  /**
   * @return list<mixed>
   */
  private function columns(Connection $connection, string $table): array {
    return $connection->fetchFirstColumn('SELECT name FROM pragma_table_info(?)', [$table]);
  }

  /**
   * @return array<string, mixed>
   */
  private function contents(string $path): array {
    $database = new \PDO('sqlite:' . $path);
    $contents = ['schema' => $this->rows($database, 'SELECT type, name, sql FROM sqlite_master ORDER BY type, name')];

    foreach ($this->rows($database, "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name") as $table) {
      self::assertIsString($table['name']);
      $contents[$table['name']] = $this->rows($database, \sprintf('SELECT * FROM "%s"', $table['name']));
    }

    return $contents;
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function rows(\PDO $database, string $query): array {
    $statement = $database->query($query);
    self::assertNotFalse($statement);

    /** @var list<array<string, mixed>> */
    return $statement->fetchAll(\PDO::FETCH_ASSOC);
  }
}
