<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261222215857;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1215')]
#[Group('sc-1220')]
final class ResourceTableTest extends KernelTestCase {
  use MigratesFromBaseline;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string NON_OWNER = '10000000-0000-4000-8000-000000000002';
  private const string PUBLIC_IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string PRIVATE_IMAGE = '20000000-0000-4000-8000-000000000002';
  private const string GUEST_IMAGE = '20000000-0000-4000-8000-000000000003';
  private const string LICENSED_IMAGE = '20000000-0000-4000-8000-000000000004';
  private const string UNLICENSED_IMAGE = '20000000-0000-4000-8000-000000000005';
  private const string COLLECTION = '40000000-0000-4000-8000-000000000001';
  private const string OTHER_COLLECTION = '40000000-0000-4000-8000-000000000002';
  private const string SHARED_UUID = '70000000-0000-4000-8000-000000000001';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  private const array images = [
    self::PUBLIC_IMAGE => ['owner' => self::OWNER, 'views' => 7, 'createdAt' => '2024-01-02 03:04:05', 'isPublic' => 1],
    self::PRIVATE_IMAGE => ['owner' => self::OWNER, 'views' => 3, 'createdAt' => '2024-02-03 04:05:06', 'isPublic' => 0],
    self::GUEST_IMAGE => ['owner' => null, 'views' => 5, 'createdAt' => '2024-03-04 05:06:07', 'isPublic' => 1],
    self::LICENSED_IMAGE => ['owner' => self::NON_OWNER, 'views' => 11, 'createdAt' => '2024-04-05 06:07:08', 'isPublic' => 1],
    self::UNLICENSED_IMAGE => ['owner' => self::OWNER, 'views' => 2, 'createdAt' => '2024-05-06 07:08:09', 'isPublic' => 0],
  ];

  private const array collections = [
    self::COLLECTION => ['owner' => self::OWNER, 'createdAt' => '2024-06-07 08:09:10'],
    self::OTHER_COLLECTION => ['owner' => self::NON_OWNER, 'createdAt' => '2024-07-08 09:10:11'],
  ];

  private const string items = <<<'SQL'
    SELECT item.uuid, item.feed_id AS collection_id, item.resource_id AS item_id, resource.type AS item_type, item.position, item.added_at
    FROM item JOIN feed ON feed.uuid = item.root_id LEFT JOIN resource ON resource.uuid = item.resource_id
    WHERE feed.type <> 'explore'
    ORDER BY item.uuid
    SQL;

  private const array moved = [
    'media' => ['user_id', 'views', 'created_at', 'is_public'],
    'collection' => ['user_id', 'created_at'],
  ];

  private const array renamed = [
    'bookmark' => 'image_id',
    'comment' => 'image_id',
    'notification' => 'reference_id',
  ];

  #[Test]
  public function aReleaseDatabaseGetsOneResourceRowPerImageAndCollectionWithTheSourceFacts(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $this->seedLegacyRows($legacy);
    $kept = [
      'image' => 'SELECT uuid, file_name, description, alt, is_public, updated_at, size, mime_type, width, height, sha1_hash FROM image ORDER BY uuid',
      'collection' => 'SELECT uuid, name, description, updated_at FROM collection ORDER BY uuid',
      'share' => 'SELECT uuid, shareable_id AS resource, shareable_type AS type, target_url, is_published FROM share ORDER BY uuid',
      'collection item' => 'SELECT uuid, collection_id, item_id, position, added_at FROM collection_item ORDER BY uuid',
    ];
    $before = \array_map($legacy->fetchAllAssociative(...), $kept);
    $links = $this->legacyLinks($legacy);
    $referencing = [
      'bookmark' => 'SELECT uuid, user_id, %s AS target FROM bookmark ORDER BY uuid',
      'comment' => 'SELECT uuid, %s AS target, user_id, content FROM comment ORDER BY uuid',
      'notification' => 'SELECT uuid, user_id, %s AS target, related_comment_id, actor_id FROM notification ORDER BY uuid',
    ];

    foreach ($referencing as $table => $query) {
      $before[$table] = $legacy->fetchAllAssociative(\sprintf($query, self::renamed[$table]));
    }
    $before['licence'] = $legacy->fetchAllAssociative('SELECT image_id, license FROM image_license ORDER BY image_id');

    $head = $this->migrate();
    $kept['image'] = "SELECT uuid, file_name, description, alt, EXISTS (SELECT 1 FROM item i JOIN feed f ON f.uuid = i.root_id WHERE f.type = 'explore' AND i.resource_id = media.uuid) AS is_public, updated_at, size, mime_type, json_extract(kind, '$.width') AS width, json_extract(kind, '$.height') AS height, sha1_hash FROM media ORDER BY uuid";
    $kept['share'] = 'SELECT s.uuid, s.resource_id AS resource, r.type, s.target_url, s.is_published FROM share s JOIN resource r ON r.uuid = s.resource_id ORDER BY s.uuid';
    $kept['collection item'] = "SELECT uuid, feed_id AS collection_id, resource_id AS item_id, position, added_at FROM item WHERE root_id NOT IN (SELECT uuid FROM feed WHERE type = 'explore') ORDER BY uuid";

    self::assertSame(
      $this->expectedResources(),
      $head->fetchAllAssociative('SELECT uuid, type, user_id, views, created_at FROM resource ORDER BY uuid'),
    );
    $after = \array_map($head->fetchAllAssociative(...), $kept);

    foreach ($referencing as $table => $query) {
      $after[$table] = $head->fetchAllAssociative(\sprintf($query, 'resource_id'));
    }

    $after['licence'] = $head->fetchAllAssociative('SELECT uuid AS image_id, license FROM media WHERE license IS NOT NULL ORDER BY uuid');

    self::assertSame($before, $after);
    self::assertSame($links, $this->migratedLinks($head));

    foreach (self::moved as $table => $columns) {
      self::assertSame([], \array_values(\array_intersect($columns, $this->columns($head, $table))), $table);
    }

    self::assertSame([], $head->fetchAllAssociative('PRAGMA foreign_key_check'));
  }

  #[Test]
  public function everyValueAndRowOutsideTheMovedColumnsIsUnchanged(): void {
    $legacy = $this->start(Baseline::version(Version20261222215857::class));
    $this->seedLegacyRows($legacy);
    $legacy->executeStatement('UPDATE image SET version = 4');
    $legacy->executeStatement('UPDATE collection SET version = 6');
    $links = $this->legacyLinks($legacy);
    $tables = \array_values(\array_diff($this->tables($legacy), ['image_to_tag', 'image', 'image_license']));
    $expected = ['media' => $this->mediaRows($legacy)];

    foreach ($tables as $table) {
      $expected[$table] = $this->rows($legacy, $table, self::moved[$table] ?? []);

      if (\array_key_exists($table, self::renamed)) {
        $expected[$table] = $this->renamedRows($expected[$table], self::renamed[$table]);
      }
    }

    $expected['share'] = \array_map($this->referencingItsResource(...), $expected['share']);
    $expected['user'] = \array_map(static fn (array $row): array => [...$row, 'token_version' => 0], $expected['user']);

    $head = $this->migrate();

    $actual = ['collection_item' => $head->fetchAllAssociative(self::items), 'media' => $this->rows($head, 'media')];

    foreach (\array_diff($tables, ['collection_item']) as $table) {
      $actual[$table] = $this->rows($head, $table);
    }

    self::assertEquals($expected, $actual);
    self::assertSame($links, $this->migratedLinks($head));
    self::assertCount(7, $head->fetchFirstColumn('SELECT uuid FROM resource'));
  }

  #[Test]
  public function theResourceTableHoldsOnlyTheSharedFactsAndTheTypeTablesCascadeFromIt(): void {
    $this->start(Baseline::empty());
    $schema = new SchemaSnapshot()->capture($this->migrate());

    self::assertArrayHasKey('resource', $schema);
    $resource = $schema['resource'];
    self::assertEqualsCanonicalizing(['uuid', 'type', 'user_id', 'views', 'created_at'], \array_keys($resource['columns']));
    self::assertSame(
      ['uuid' => [true, 1], 'type' => [true, 0], 'user_id' => [false, 0], 'views' => [true, 0], 'created_at' => [true, 0]],
      $this->shape($resource['columns'], ['uuid', 'type', 'user_id', 'views', 'created_at']),
    );
    self::assertSame(['user_id -> user'], \array_keys($resource['foreignKeys']));

    $indexed = [];

    foreach ($resource['indexes'] as $index) {
      /** @var list<array{name: string}> $columns */
      $columns = $index['columns'];
      $indexed[] = \array_column($columns, 'name');
    }

    self::assertContains(['user_id', 'created_at'], $indexed);
    self::assertContains(['type'], $indexed);

    foreach (self::moved as $table => $columns) {
      self::assertSame(1, $schema[$table]['columns']['uuid']['primaryKey'] ?? null, $table);
      self::assertSame([], \array_values(\array_intersect($columns, \array_keys($schema[$table]['columns']))), $table);
      $key = $schema[$table]['foreignKeys']['uuid -> resource'] ?? null;
      self::assertIsArray($key, $table);
      self::assertSame(['uuid'], $key['to'], $table);
      self::assertSame('CASCADE', $key['onDelete'], $table);
    }
  }

  /**
   * @return iterable<string, array{string, string, array<string, int|string>}>
   */
  public static function typeRows(): iterable {
    yield 'image' => ['media', 'image', [
      'file_name' => 'bare.png',
      'description' => '',
      'size' => 1,
      'mime_type' => 'image/png',
      'kind' => '{"type":"image","width":1,"height":1}',
    ]];
    yield 'collection' => ['collection', 'collection', ['name' => 'bare', 'description' => '']];
  }

  /**
   * @param array<string, int|string> $values
   */
  #[Test]
  #[DataProvider('typeRows')]
  public function aTypeRowWithoutAResourceRowIsRefused(string $table, string $type, array $values): void {
    $this->start(Baseline::empty());
    $head = $this->migrate();
    $head->executeStatement('PRAGMA foreign_keys = ON');
    $row = ['uuid' => self::MISSING, ...$values];

    try {
      $head->insert($table, $row);
      self::fail('A row without a resource row was stored.');
    } catch (ForeignKeyConstraintViolationException) {
      self::assertSame([], $head->fetchFirstColumn(\sprintf('SELECT uuid FROM "%s"', $table)));
    }

    $head->insert('resource', ['uuid' => self::MISSING, 'type' => $type, 'views' => 0, 'created_at' => self::seededAt]);
    $head->insert($table, $row);

    self::assertSame([self::MISSING], $head->fetchFirstColumn(\sprintf('SELECT uuid FROM "%s"', $table)));
  }

  #[Test]
  public function deletingAResourceRowRemovesItsImageOrCollectionAndTheRowsThatCascadeFromIt(): void {
    $this->seedLegacyRows($this->start(Baseline::release('v1.14.8')));
    $head = $this->migrate();
    $head->executeStatement('PRAGMA foreign_keys = ON');

    $head->delete('resource', ['uuid' => self::PRIVATE_IMAGE]);
    $head->delete('resource', ['uuid' => self::COLLECTION]);

    self::assertEqualsCanonicalizing(
      [self::PUBLIC_IMAGE, self::GUEST_IMAGE, self::LICENSED_IMAGE, self::UNLICENSED_IMAGE],
      $head->fetchFirstColumn('SELECT uuid FROM media'),
    );
    self::assertSame([self::OTHER_COLLECTION], $head->fetchFirstColumn('SELECT uuid FROM collection'));
    self::assertSame([], $head->fetchFirstColumn('SELECT uuid FROM comment WHERE resource_id = ?', [self::PRIVATE_IMAGE]));
    self::assertSame([], $head->fetchFirstColumn('SELECT tag_id FROM resource_tag WHERE resource_id = ?', [self::PRIVATE_IMAGE]));
    self::assertSame([], $head->fetchFirstColumn('SELECT uuid FROM item WHERE feed_id = ?', [self::COLLECTION]));
  }

  #[Test]
  public function aUuidUsedByAnImageAndACollectionFailsTheMigrationAndKeepsBothRows(): void {
    $legacy = $this->start(Baseline::version(Version20261222215857::class));
    $this->seedUser($legacy, self::OWNER, 'owner');
    $this->seedImage($legacy, self::SHARED_UUID, self::OWNER);
    $this->seedCollection($legacy, self::SHARED_UUID, self::OWNER);
    $failure = null;

    try {
      $this->migrate();
    } catch (\Throwable $exception) {
      $failure = $exception;
    }

    self::assertNotNull($failure, 'The migration accepted one uuid for an image and a collection.');
    self::assertSame([self::SHARED_UUID], $legacy->fetchFirstColumn('SELECT uuid FROM image'));
    self::assertSame([self::SHARED_UUID], $legacy->fetchFirstColumn('SELECT uuid FROM collection'));
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function legacyLinks(Connection $connection): array {
    return $connection->fetchAllAssociative('SELECT image_id, tag_id FROM image_to_tag ORDER BY image_id, tag_id');
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function migratedLinks(Connection $connection): array {
    return $connection->fetchAllAssociative('SELECT resource_id AS image_id, tag_id FROM resource_tag ORDER BY resource_id, tag_id');
  }

  private function seedLegacyRows(Connection $connection): void {
    $this->seedUser($connection, self::OWNER, 'owner');
    $this->seedUser($connection, self::NON_OWNER, 'nonowner');

    foreach (self::images as $id => $image) {
      $this->seedImage($connection, $id, $image['owner']);
      $connection->update('image', [
        'views' => $image['views'],
        'created_at' => $image['createdAt'],
        'updated_at' => '2025-02-02 02:02:02',
        'is_public' => $image['isPublic'],
        'alt' => 'alt of ' . $id,
        'sha1_hash' => \sha1($id),
      ], ['uuid' => $id]);
    }

    foreach (self::collections as $id => $collection) {
      $this->seedCollection($connection, $id, $collection['owner']);
      $connection->update('collection', [
        'created_at' => $collection['createdAt'],
        'updated_at' => '2025-03-03 03:03:03',
        'description' => 'about ' . $id,
      ], ['uuid' => $id]);
    }

    $connection->insert('image_license', [
      'uuid' => '30000000-0000-4000-8000-000000000001',
      'image_id' => self::LICENSED_IMAGE,
      'license' => 'cc-by',
    ]);
    $this->seedTag($connection, '80000000-0000-4000-8000-000000000001', self::OWNER);

    foreach ([self::PUBLIC_IMAGE, self::PRIVATE_IMAGE] as $imageId) {
      $connection->insert('image_to_tag', ['image_id' => $imageId, 'tag_id' => '80000000-0000-4000-8000-000000000001']);
    }

    $this->seedComment($connection, '60000000-0000-4000-8000-000000000001', self::PUBLIC_IMAGE, self::NON_OWNER);
    $this->seedComment($connection, '60000000-0000-4000-8000-000000000002', self::PRIVATE_IMAGE, self::OWNER);
    $this->seedBookmark($connection, '90000000-0000-4000-8000-000000000001', self::NON_OWNER, self::PUBLIC_IMAGE);
    $this->seedNotification($connection, 'a0000000-0000-4000-8000-000000000001', self::OWNER, self::PUBLIC_IMAGE, self::NON_OWNER);
    $this->seedShare($connection, 'b0000000-0000-4000-8000-000000000001', self::PUBLIC_IMAGE);
    $this->seedItem($connection, 'c0000000-0000-4000-8000-000000000001', self::COLLECTION, self::PRIVATE_IMAGE);
    $this->seedItem($connection, 'c0000000-0000-4000-8000-000000000002', self::OTHER_COLLECTION, self::LICENSED_IMAGE);
  }

  /**
   * @param array<string, mixed> $share
   * @return array<string, mixed>
   */
  private function referencingItsResource(array $share): array {
    $share['resource_id'] = $share['shareable_id'];
    unset($share['shareable_id'], $share['shareable_type']);

    return $share;
  }

  /**
   * @return list<array{uuid: string, type: string, user_id: ?string, views: int, created_at: string}>
   */
  private function expectedResources(): array {
    $rows = [];

    foreach (self::images as $id => $image) {
      $rows[] = ['uuid' => $id, 'type' => 'image', 'user_id' => $image['owner'], 'views' => $image['views'], 'created_at' => $image['createdAt']];
    }

    foreach (self::collections as $id => $collection) {
      $rows[] = ['uuid' => $id, 'type' => 'collection', 'user_id' => $collection['owner'], 'views' => 0, 'created_at' => $collection['createdAt']];
    }

    return $rows;
  }

  /**
   * @return list<mixed>
   */
  private function columns(Connection $connection, string $table): array {
    return $connection->fetchFirstColumn('SELECT name FROM pragma_table_info(?)', [$table]);
  }

  /**
   * @return list<string>
   */
  private function tables(Connection $connection): array {
    /** @var list<string> $tables */
    $tables = $connection->fetchFirstColumn(
      <<<'SQL'
        SELECT name FROM sqlite_master
        WHERE type = 'table' AND name NOT LIKE 'sqlite_%'
          AND name NOT IN ('doctrine_migration_versions', 'data_migration_versions')
        ORDER BY name
        SQL,
    );

    return $tables;
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function mediaRows(Connection $connection): array {
    $rows = $connection->fetchAllAssociative('SELECT image.uuid, image.file_name, image.mime_type, image.size, image.width, image.height, image.sha1_hash, image.description, image.alt, image.updated_at, image_license.license, image.version FROM image LEFT JOIN image_license ON image_license.image_id = image.uuid');
    \usort($rows, static fn (array $left, array $right): int => \strcmp($left['uuid'], $right['uuid']));

    return \array_map(static fn (array $row): array => [
      ...\array_diff_key($row, ['width' => null, 'height' => null]),
      'kind' => \json_encode(['type' => 'image', 'width' => $row['width'], 'height' => $row['height']], JSON_THROW_ON_ERROR),
    ], $rows);
  }

  /**
   * @param list<string> $without
   * @return list<array<string, mixed>>
   */
  private function rows(Connection $connection, string $table, array $without = []): array {
    $rows = \array_map(
      static fn (array $row): array => \array_diff_key($row, \array_flip($without)),
      $connection->fetchAllAssociative(\sprintf('SELECT * FROM "%s"', $table)),
    );
    \usort($rows, static fn (array $left, array $right): int => \strcmp(
      \implode('|', [$left['uuid'] ?? '', $left['image_id'] ?? '', $left['tag_id'] ?? '', $left['user_id'] ?? '']),
      \implode('|', [$right['uuid'] ?? '', $right['image_id'] ?? '', $right['tag_id'] ?? '', $right['user_id'] ?? '']),
    ));

    return $rows;
  }

  /**
   * @param list<array<string, mixed>> $rows
   * @return list<array<string, mixed>>
   */
  private function renamedRows(array $rows, string $column): array {
    return \array_map(
      static function (array $row) use ($column): array {
        $row['resource_id'] = $row[$column];
        unset($row[$column]);

        return $row;
      },
      $rows,
    );
  }

  /**
   * @param array<string, array<string, mixed>> $columns
   * @param list<string> $names
   * @return array<string, array{mixed, mixed}>
   */
  private function shape(array $columns, array $names): array {
    $shape = [];

    foreach ($names as $name) {
      $shape[$name] = [$columns[$name]['notNull'] ?? null, $columns[$name]['primaryKey'] ?? null];
    }

    return $shape;
  }
}
