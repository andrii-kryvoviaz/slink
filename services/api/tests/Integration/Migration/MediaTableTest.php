<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Infrastructure\Persistence\Types\KindType;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261224172611;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1225')]
final class MediaTableTest extends HttpTestCase {
  use MigratesFromBaseline;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string NON_OWNER = '10000000-0000-4000-8000-000000000002';
  private const string LICENSED_IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string UNLICENSED_IMAGE = '20000000-0000-4000-8000-000000000002';
  private const string GUEST_IMAGE = '20000000-0000-4000-8000-000000000003';
  private const string HASHLESS_IMAGE = '20000000-0000-4000-8000-000000000004';
  private const string COLLECTION = '40000000-0000-4000-8000-000000000001';
  private const string OTHER_COLLECTION = '40000000-0000-4000-8000-000000000002';
  private const string TAG = '80000000-0000-4000-8000-000000000001';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  private const array owners = [
    self::LICENSED_IMAGE => self::OWNER,
    self::UNLICENSED_IMAGE => self::OWNER,
    self::GUEST_IMAGE => null,
    self::HASHLESS_IMAGE => self::NON_OWNER,
  ];

  private const array files = [
    self::LICENSED_IMAGE => [
      'file_name' => 'licensed.png',
      'mime_type' => 'image/png',
      'size' => 101,
      'width' => 11,
      'height' => 21,
      'sha1_hash' => '1111111111111111111111111111111111111111',
      'description' => 'Tom &amp; Jerry &lt;b&gt;',
      'alt' => 'a cat and a mouse',
      'updated_at' => '2025-02-02 02:02:02',
    ],
    self::UNLICENSED_IMAGE => [
      'file_name' => 'unlicensed.jpg',
      'mime_type' => 'image/jpeg',
      'size' => 102,
      'width' => 12,
      'height' => 22,
      'sha1_hash' => '2222222222222222222222222222222222222222',
      'description' => '',
      'alt' => '',
      'updated_at' => null,
    ],
    self::GUEST_IMAGE => [
      'file_name' => 'guest.webp',
      'mime_type' => 'image/webp',
      'size' => 103,
      'width' => 13,
      'height' => 23,
      'sha1_hash' => '3333333333333333333333333333333333333333',
      'description' => 'by a guest',
      'alt' => '',
      'updated_at' => null,
    ],
    self::HASHLESS_IMAGE => [
      'file_name' => 'hashless.gif',
      'mime_type' => 'image/gif',
      'size' => 104,
      'width' => 14,
      'height' => 24,
      'sha1_hash' => null,
      'description' => 'never hashed',
      'alt' => 'old upload',
      'updated_at' => '2025-03-03 03:03:03',
    ],
  ];

  private const array typed = [
    self::LICENSED_IMAGE => ['description' => 'Tom & Jerry <b>'],
  ];

  private const array licenses = [
    self::LICENSED_IMAGE => 'cc-by',
    self::HASHLESS_IMAGE => 'cc0',
  ];

  private const array kept = [
    'bookmark',
    'collection',
    'comment',
    'feed',
    'item',
    'notification',
    'resource',
    'resource_tag',
    'share',
    'tag',
    'user',
  ];

  #[Test]
  public function everyImageGetsAMediaRowWithItsFileFactsTextAndLicense(): void {
    $previous = $this->previousDatabase();
    $resources = $this->rows($previous, 'resource');

    $head = $this->migrate();

    self::assertEquals(
      $this->expectedMedia(),
      $head->fetchAllAssociative(
        'SELECT uuid, file_name, mime_type, size, json_extract(kind, \'$.width\') AS width, json_extract(kind, \'$.height\') AS height, sha1_hash, description, alt, updated_at, license, version FROM media ORDER BY uuid',
      ),
    );
    self::assertSame($resources, $this->rows($head, 'resource'));
  }

  #[Test]
  public function aSizeThatIsNoWholeNumberIsStoredAsTheNumberItWasReadAs(): void {
    $previous = $this->previousDatabase();
    $previous->executeStatement("UPDATE image SET width = '', height = 800.5 WHERE uuid = ?", [self::LICENSED_IMAGE]);
    self::assertSame(
      ['text', 'real'],
      $previous->fetchNumeric('SELECT typeof(width), typeof(height) FROM image WHERE uuid = ?', [self::LICENSED_IMAGE]),
    );

    $stored = $this->migrate()->fetchOne('SELECT kind FROM media WHERE uuid = ?', [self::LICENSED_IMAGE]);

    self::assertSame('{"type":"image","width":0,"height":800}', $stored);
    self::assertEquals(new Image(0, 800), new KindType()->convertToPHPValue($stored, new SQLitePlatform()));
  }

  #[Test]
  public function theImageTablesAreDroppedAndEveryOtherRowStays(): void {
    $previous = $this->previousDatabase();
    $before = $this->contents($previous);

    $head = $this->migrate();

    self::assertSame(
      [],
      $head->fetchFirstColumn("SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('image', 'image_license')"),
    );
    self::assertSame($before, $this->contents($head));
    self::assertSame(
      [
        ['uuid' => self::COLLECTION, 'name' => 'Legacy', 'description' => 'about the first'],
        ['uuid' => self::OTHER_COLLECTION, 'name' => 'Legacy', 'description' => 'about the second'],
      ],
      $head->fetchAllAssociative('SELECT uuid, name, description FROM collection ORDER BY uuid'),
    );
  }

  #[Test]
  public function theForeignKeysAndUniqueConstraintsStayIntact(): void {
    $previous = $this->previousDatabase();
    $before = $this->constraints($previous);

    $head = $this->migrate();

    self::assertSame($before, $this->constraints($head));
    self::assertSame([], $head->fetchAllAssociative('PRAGMA foreign_key_check'));
    $media = new SchemaSnapshot()->capture($head)['media'];
    self::assertSame(1, $media['columns']['uuid']['primaryKey'] ?? null);
    $key = $media['foreignKeys']['uuid -> resource'] ?? null;
    self::assertIsArray($key);
    self::assertSame([['uuid'], 'CASCADE'], [$key['to'], $key['onDelete']]);
  }

  #[Test]
  public function aSecondMediaRowOrOneWithoutAResourceIsRefused(): void {
    $this->previousDatabase();
    $head = $this->migrate();
    $head->executeStatement('PRAGMA foreign_keys = ON');
    $row = $head->fetchAssociative('SELECT * FROM media WHERE uuid = ?', [self::LICENSED_IMAGE]);
    self::assertIsArray($row);

    $duplicate = $this->failureOf(static fn () => $head->insert('media', $row));
    $orphan = $this->failureOf(static fn () => $head->insert('media', [...$row, 'uuid' => self::MISSING]));

    self::assertInstanceOf(UniqueConstraintViolationException::class, $duplicate);
    self::assertInstanceOf(ForeignKeyConstraintViolationException::class, $orphan);
  }

  #[Test]
  public function deletingAResourceRemovesItsMediaRow(): void {
    $this->previousDatabase();
    $head = $this->migrate();
    $head->executeStatement('PRAGMA foreign_keys = ON');

    $head->delete('resource', ['uuid' => self::LICENSED_IMAGE]);
    $head->delete('resource', ['uuid' => self::GUEST_IMAGE]);

    self::assertSame(
      [self::UNLICENSED_IMAGE, self::HASHLESS_IMAGE],
      $head->fetchFirstColumn('SELECT uuid FROM media ORDER BY uuid'),
    );
  }

  #[Test]
  public function theShareSeedingDataMigrationStillRunsOnALegacyDatabase(): void {
    $this->seedLegacyRows($this->start(Baseline::release('v1.14.8')));

    $head = $this->migrate(data: true);

    self::assertSame(
      \array_keys(self::files),
      $head->fetchFirstColumn(
        "SELECT s.resource_id FROM share s JOIN resource r ON r.uuid = s.resource_id WHERE r.type = 'image' ORDER BY s.resource_id",
      ),
    );
  }

  private function previousDatabase(): Connection {
    $this->seedLegacyRows($this->start(Baseline::release('v1.14.8')));
    $connection = $this->migrateThrough(Version20261224172611::class);
    $connection->executeStatement('UPDATE image SET version = 4 WHERE uuid = ?', [self::LICENSED_IMAGE]);

    return $connection;
  }

  private function migrateThrough(string $migration): Connection {
    $factory = $this->factory();
    $connection = $factory->getConnection();
    $connection->executeStatement(\sprintf('PRAGMA foreign_keys = %d', $this->enforced));
    $pending = $this->versions($factory->getMigrationStatusCalculator()->getNewMigrations()->getItems());
    $this->execute($factory, \array_values(\array_filter(
      $pending,
      static fn (Version $version): bool => \strcmp((string) $version, $migration) <= 0,
    )));

    return $connection;
  }

  private function seedLegacyRows(Connection $connection): void {
    $this->seedUser($connection, self::OWNER, 'owner');
    $this->seedUser($connection, self::NON_OWNER, 'nonOwner');

    foreach (self::files as $id => $file) {
      $this->seedImage($connection, $id, self::owners[$id]);
      $connection->update('image', $file, ['uuid' => $id]);
    }

    $license = 0;

    foreach (self::licenses as $imageId => $value) {
      $connection->insert('image_license', [
        'uuid' => \sprintf('30000000-0000-4000-8000-%012d', ++$license),
        'image_id' => $imageId,
        'license' => $value,
      ]);
    }

    $this->seedCollection($connection, self::COLLECTION, self::OWNER);
    $this->seedCollection($connection, self::OTHER_COLLECTION, self::NON_OWNER);
    $connection->update('collection', ['description' => 'about the first'], ['uuid' => self::COLLECTION]);
    $connection->update('collection', ['description' => 'about the second'], ['uuid' => self::OTHER_COLLECTION]);
    $this->seedItem($connection, 'c0000000-0000-4000-8000-000000000001', self::COLLECTION, self::LICENSED_IMAGE);
    $this->seedItem($connection, 'c0000000-0000-4000-8000-000000000002', self::OTHER_COLLECTION, self::HASHLESS_IMAGE);
    $this->seedTag($connection, self::TAG, self::OWNER);
    $connection->insert('image_to_tag', ['image_id' => self::LICENSED_IMAGE, 'tag_id' => self::TAG]);
    $this->seedShare($connection, 'b0000000-0000-4000-8000-000000000001', self::LICENSED_IMAGE);
    $connection->update('share', ['target_url' => '/image/licensed.png'], ['uuid' => 'b0000000-0000-4000-8000-000000000001']);
    $this->seedBookmark($connection, '90000000-0000-4000-8000-000000000001', self::NON_OWNER, self::LICENSED_IMAGE);
    $this->seedComment($connection, '60000000-0000-4000-8000-000000000001', self::LICENSED_IMAGE, self::NON_OWNER);
    $this->seedNotification($connection, 'a0000000-0000-4000-8000-000000000001', self::OWNER, self::LICENSED_IMAGE, self::NON_OWNER);
  }

  /**
   * @return list<array<string, int|string|null>>
   */
  private function expectedMedia(): array {
    $rows = [];

    foreach (self::files as $id => $file) {
      $version = 1;

      if ($id === self::LICENSED_IMAGE) {
        $version = 4;
      }

      $rows[] = ['uuid' => $id, ...$file, ...(self::typed[$id] ?? []), 'license' => self::licenses[$id] ?? null, 'version' => $version];
    }

    return $rows;
  }

  /**
   * @return list<string>
   */
  private function rows(Connection $connection, string $table): array {
    $rows = \array_map(
      static fn (array $row): string => \json_encode($row, \JSON_THROW_ON_ERROR),
      $connection->fetchAllAssociative(\sprintf('SELECT * FROM "%s"', $table)),
    );
    \sort($rows);

    return $rows;
  }

  /**
   * @return array<string, list<string>>
   */
  private function contents(Connection $connection): array {
    $contents = [];

    foreach (self::kept as $table) {
      $contents[$table] = $this->rows($connection, $table);
      self::assertNotSame([], $contents[$table], $table);
    }

    return $contents;
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  private function constraints(Connection $connection): array {
    $schema = new SchemaSnapshot()->capture($connection);
    $constraints = [];

    foreach (self::kept as $table) {
      $indexes = $schema[$table]['indexes'];
      $foreignKeys = $schema[$table]['foreignKeys'];
      \ksort($indexes);
      \ksort($foreignKeys);
      $constraints[$table] = ['indexes' => $indexes, 'foreignKeys' => $foreignKeys];
    }

    return $constraints;
  }

  private function failureOf(\Closure $write): ?\Throwable {
    try {
      $write();
    } catch (\Throwable $failure) {
      return $failure;
    }

    return null;
  }
}
