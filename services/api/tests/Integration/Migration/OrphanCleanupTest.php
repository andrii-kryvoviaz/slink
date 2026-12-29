<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20260713205455;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261128000000;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

#[Group('sc-2140')]
#[Group('sc-1215')]
#[Group('sc-1220')]
#[Group('sc-1225')]
final class OrphanCleanupTest extends KernelTestCase {
  use MigratesFromBaseline;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string GUEST_IMAGE = '20000000-0000-4000-8000-000000000002';
  private const string ORPHAN_IMAGE = '20000000-0000-4000-8000-000000000003';
  private const string TAG = '30000000-0000-4000-8000-000000000001';
  private const string CHILD_TAG = '30000000-0000-4000-8000-000000000002';
  private const string ORPHAN_TAG = '30000000-0000-4000-8000-000000000003';
  private const string STRAY_TAG = '30000000-0000-4000-8000-000000000004';
  private const string COLLECTION = '40000000-0000-4000-8000-000000000001';
  private const string ORPHAN_COLLECTION = '40000000-0000-4000-8000-000000000002';
  private const string ITEM = '50000000-0000-4000-8000-000000000001';
  private const string ORPHAN_ITEM = '50000000-0000-4000-8000-000000000002';
  private const string COMMENT = '60000000-0000-4000-8000-000000000001';
  private const string REPLY = '60000000-0000-4000-8000-000000000002';
  private const string GUEST_COMMENT = '60000000-0000-4000-8000-000000000003';
  private const string COMMENT_WITHOUT_IMAGE = '60000000-0000-4000-8000-000000000004';
  private const string COMMENT_WITHOUT_USER = '60000000-0000-4000-8000-000000000005';
  private const string COMMENT_WITHOUT_PARENT = '60000000-0000-4000-8000-000000000006';
  private const string BOOKMARK = '70000000-0000-4000-8000-000000000001';
  private const string BOOKMARK_WITHOUT_IMAGE = '70000000-0000-4000-8000-000000000002';
  private const string BOOKMARK_WITHOUT_USER = '70000000-0000-4000-8000-000000000003';
  private const string NOTIFICATION = '80000000-0000-4000-8000-000000000001';
  private const string NOTIFICATION_WITHOUT_USER = '80000000-0000-4000-8000-000000000002';
  private const string NOTIFICATION_WITHOUT_IMAGE = '80000000-0000-4000-8000-000000000003';
  private const string NOTIFICATION_WITHOUT_ACTOR = '80000000-0000-4000-8000-000000000004';
  private const string NOTIFICATION_WITHOUT_COMMENT = '80000000-0000-4000-8000-000000000005';
  private const string SHARE = '90000000-0000-4000-8000-000000000001';
  private const string SHORT_URL = 'a0000000-0000-4000-8000-000000000001';
  private const string ORPHAN_SHORT_URL = 'a0000000-0000-4000-8000-000000000002';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  private const array items = [
    'uuid' => 'item.uuid',
    'collection_id' => 'item.feed_id',
    'item_id' => 'item.resource_id',
    'item_type' => 'resource.type',
    'position' => 'item.position',
    'added_at' => 'item.added_at',
  ];

  private const array keys = [
    'user' => ['uuid'],
    'user_to_role' => ['user_id', 'role'],
    'image' => ['uuid'],
    'tag' => ['uuid'],
    'image_to_tag' => ['image_id', 'tag_id'],
    'collection' => ['uuid'],
    'collection_item' => ['uuid'],
    'comment' => ['uuid'],
    'bookmark' => ['uuid'],
    'notification' => ['uuid'],
    'share' => ['uuid'],
    'short_url' => ['uuid'],
  ];

  #[Test]
  public function everyLegacyOrphanIsRemovedOrClearedAndValidRowsStayAsTheyWere(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $this->seedValidRows($legacy);
    $this->seedOrphans($legacy);
    $columns = $this->columnsOf($legacy);
    $expected = $this->tables($legacy, $columns);

    foreach ($this->removed() as [$table, $key]) {
      self::assertArrayHasKey($key, $expected[$table]);
      unset($expected[$table][$key]);
    }

    foreach ($this->cleared() as [$table, $key, $column]) {
      self::assertArrayHasKey($key, $expected[$table]);
      $expected[$table][$key][$column] = null;
    }

    $expected['tag'][self::CHILD_TAG]['path'] = \sprintf('#%s/%s', self::TAG, self::CHILD_TAG);

    $head = $this->migrate();

    self::assertSame(
      \array_values($expected['image_to_tag']),
      $head->fetchAllAssociative('SELECT resource_id AS image_id, tag_id FROM resource_tag'),
    );
    self::assertSame(
      \array_values($expected['collection_item']),
      $head->fetchAllAssociative($this->migratedItems($columns['collection_item'])),
    );
    $carried = \array_values(\array_intersect($columns['image'], [...$head->fetchFirstColumn("SELECT name FROM pragma_table_info('media')"), 'width', 'height']));
    $media = "SELECT *, json_extract(kind, '$.width') AS width, json_extract(kind, '$.height') AS height FROM media";
    self::assertSame(
      \array_values($this->only(['image' => $expected['image']], ['image' => $carried])['image']),
      $head->fetchAllAssociative(\sprintf('SELECT "%s" FROM (%s) ORDER BY uuid', \implode('", "', $carried), $media)),
    );
    unset($expected['image_to_tag'], $columns['image_to_tag'], $expected['collection_item'], $columns['collection_item'], $expected['image'], $columns['image']);
    $kept = $this->columnsOf($head);
    $actual = $this->tables($head, $this->shared($columns, $kept));
    self::assertSame($this->only($expected, $kept), $actual);
    self::assertNull($head->fetchOne('SELECT user_id FROM resource WHERE uuid = ?', [self::ORPHAN_IMAGE]));
    self::assertSame([self::ITEM], $head->fetchFirstColumn('SELECT uuid FROM item ORDER BY uuid'));
    self::assertSame([], $head->fetchAllAssociative('PRAGMA foreign_key_check'));
  }

  #[Test]
  public function rowsThatTheCleanupItselfOrphansAreCleanedToo(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $this->seedUser($legacy, self::OWNER, 'owner');
    $this->seedImage($legacy, self::IMAGE, self::OWNER);
    $this->seedCollection($legacy, self::ORPHAN_COLLECTION, self::MISSING);
    $this->seedItem($legacy, self::ORPHAN_ITEM, self::ORPHAN_COLLECTION, self::IMAGE);
    $this->seedTag($legacy, self::ORPHAN_TAG, self::MISSING);
    $this->seedTag($legacy, self::CHILD_TAG, self::OWNER, self::ORPHAN_TAG);
    $legacy->insert('image_to_tag', ['image_id' => self::IMAGE, 'tag_id' => self::ORPHAN_TAG]);
    $this->seedComment($legacy, self::COMMENT_WITHOUT_IMAGE, self::MISSING, self::OWNER);
    $this->seedComment($legacy, self::REPLY, self::IMAGE, self::OWNER, self::COMMENT_WITHOUT_IMAGE);
    $this->seedNotification($legacy, self::NOTIFICATION, self::OWNER, self::IMAGE, self::OWNER, self::COMMENT_WITHOUT_IMAGE);

    $head = $this->migrate();

    self::assertSame([], $head->fetchFirstColumn('SELECT uuid FROM item'));
    self::assertSame([], $head->fetchFirstColumn('SELECT tag_id FROM resource_tag'));
    self::assertSame(
      [['uuid' => self::CHILD_TAG, 'parent_id' => null]],
      $head->fetchAllAssociative('SELECT uuid, parent_id FROM tag'),
    );
    self::assertSame(
      [['uuid' => self::REPLY, 'referenced_comment_id' => null]],
      $head->fetchAllAssociative('SELECT uuid, referenced_comment_id FROM comment'),
    );
    self::assertSame(
      [['uuid' => self::NOTIFICATION, 'related_comment_id' => null]],
      $head->fetchAllAssociative('SELECT uuid, related_comment_id FROM notification'),
    );
    self::assertSame([], $head->fetchAllAssociative('PRAGMA foreign_key_check'));
  }

  #[Test]
  #[TestWith(['v1.14.8'])]
  #[TestWith(['v1.14.9'])]
  public function aTagWithoutItsParentBecomesARootWithTheRightPaths(string $release): void {
    $legacy = $this->start(Baseline::release($release));
    $this->seedUser($legacy, self::OWNER, 'owner');
    $this->seedTag($legacy, self::STRAY_TAG, self::OWNER, self::MISSING);
    $this->seedTag($legacy, self::CHILD_TAG, self::OWNER, self::STRAY_TAG);
    $this->seedTag($legacy, self::TAG, self::OWNER);
    $legacy->update('tag', ['path' => '#gone/' . self::STRAY_TAG], ['uuid' => self::STRAY_TAG]);
    $legacy->update('tag', ['path' => '#gone/' . self::STRAY_TAG . '/' . self::CHILD_TAG], ['uuid' => self::CHILD_TAG]);

    $head = $this->migrate();

    self::assertSame(
      [
        ['uuid' => self::TAG, 'parent_id' => null, 'path' => '#' . self::TAG],
        ['uuid' => self::CHILD_TAG, 'parent_id' => self::STRAY_TAG, 'path' => '#' . self::STRAY_TAG . '/' . self::CHILD_TAG],
        ['uuid' => self::STRAY_TAG, 'parent_id' => null, 'path' => '#' . self::STRAY_TAG],
      ],
      $head->fetchAllAssociative('SELECT uuid, parent_id, path FROM tag ORDER BY uuid'),
    );
  }

  #[Test]
  public function aDatabaseBeforeTheUserTableRebuildKeepsEveryRowAndEndsWithForeignKeysOn(): void {
    $legacy = $this->start(Baseline::version(Version20260713205455::class));
    $this->seedUser($legacy, self::OWNER, 'owner');
    $this->seedImage($legacy, self::IMAGE, self::OWNER);
    $this->seedImage($legacy, self::GUEST_IMAGE, null);
    $this->seedCollection($legacy, self::COLLECTION, self::OWNER);
    $this->seedItem($legacy, self::ITEM, self::COLLECTION, self::IMAGE);
    $this->seedItem($legacy, self::ORPHAN_ITEM, self::COLLECTION, self::GUEST_IMAGE);

    $head = $this->command();

    self::assertSame([self::OWNER], $head->fetchFirstColumn('SELECT uuid FROM "user"'));
    self::assertSame([self::COLLECTION], $head->fetchFirstColumn('SELECT uuid FROM collection'));
    self::assertSame(
      [self::ITEM, self::ORPHAN_ITEM],
      $head->fetchFirstColumn('SELECT uuid FROM item ORDER BY uuid'),
    );
    self::assertEquals(1, $head->fetchOne('PRAGMA foreign_keys'));
  }

  #[Test]
  public function olderTableRebuildsRunOverOrphansThatAreOnlyRemovedLater(): void {
    $legacy = $this->start(Baseline::version(Version20260713205455::class));
    $this->seedUser($legacy, self::OWNER, 'owner');
    $this->seedImage($legacy, self::IMAGE, self::OWNER);
    $this->seedCollection($legacy, self::ORPHAN_COLLECTION, self::MISSING);
    $this->seedComment($legacy, self::COMMENT_WITHOUT_USER, self::IMAGE, self::MISSING);

    $head = $this->command();

    self::assertSame([], $head->fetchFirstColumn('SELECT uuid FROM collection'));
    self::assertSame([], $head->fetchFirstColumn('SELECT uuid FROM comment'));
  }

  #[Test]
  public function theMigrationCommandEnforcesForeignKeysAgainAfterRebuildingTables(): void {
    $this->start(Baseline::version(Version20261128000000::class));

    $connection = $this->command();

    self::assertEquals(1, $connection->fetchOne('PRAGMA foreign_keys'));
    self::assertSame(
      'CASCADE',
      $connection->fetchOne("SELECT on_delete FROM pragma_foreign_key_list('comment') WHERE \"from\" = 'resource_id'"),
    );
  }

  /**
   * @param list<string> $columns
   */
  private function migratedItems(array $columns): string {
    $selected = \array_map(static fn (string $column): string => self::items[$column] . ' AS ' . $column, $columns);

    return \sprintf(
      'SELECT %s FROM item LEFT JOIN resource ON resource.uuid = item.resource_id ORDER BY item.uuid',
      \implode(', ', $selected),
    );
  }

  private function command(): Connection {
    self::ensureKernelShutdown();
    $kernel = static::bootKernel(['environment' => 'test']);

    $application = new Application($kernel);
    $application->setAutoExit(false);
    $output = new BufferedOutput();
    $status = $application->run(
      new ArrayInput(['command' => 'doctrine:migrations:migrate', '--em' => 'read_model', '--no-interaction' => true, '--verbose' => true]),
      $output,
    );
    self::assertSame(0, $status, $output->fetch());

    return $this->factory()->getConnection();
  }

  private function seedValidRows(Connection $connection): void {
    $connection->executeStatement("INSERT OR IGNORE INTO user_role (role, name) VALUES ('ROLE_USER', 'User')");
    $this->seedUser($connection, self::OWNER, 'owner');
    $connection->insert('user_to_role', ['user_id' => self::OWNER, 'role' => 'ROLE_USER']);
    $this->seedImage($connection, self::IMAGE, self::OWNER);
    $this->seedImage($connection, self::GUEST_IMAGE, null);
    $this->seedTag($connection, self::TAG, self::OWNER);
    $this->seedTag($connection, self::CHILD_TAG, self::OWNER, self::TAG);
    $connection->insert('image_to_tag', ['image_id' => self::IMAGE, 'tag_id' => self::TAG]);
    $this->seedCollection($connection, self::COLLECTION, self::OWNER);
    $this->seedItem($connection, self::ITEM, self::COLLECTION, self::IMAGE);
    $this->seedComment($connection, self::COMMENT, self::IMAGE, self::OWNER);
    $this->seedComment($connection, self::REPLY, self::IMAGE, self::OWNER, self::COMMENT);
    $this->seedBookmark($connection, self::BOOKMARK, self::OWNER, self::IMAGE);
    $this->seedNotification($connection, self::NOTIFICATION, self::OWNER, self::IMAGE, self::OWNER, self::COMMENT);
    $this->seedShare($connection, self::SHARE, self::IMAGE);
    $connection->insert('short_url', ['uuid' => self::SHORT_URL, 'share_id' => self::SHARE, 'short_code' => 'valid']);
  }

  private function seedOrphans(Connection $connection): void {
    $this->seedImage($connection, self::ORPHAN_IMAGE, self::MISSING);
    $this->seedComment($connection, self::GUEST_COMMENT, self::ORPHAN_IMAGE, self::OWNER);
    $this->seedCollection($connection, self::ORPHAN_COLLECTION, self::MISSING);
    $this->seedTag($connection, self::ORPHAN_TAG, self::MISSING);
    $connection->insert('user_to_role', ['user_id' => self::MISSING, 'role' => 'ROLE_USER']);
    $connection->insert('user_to_role', ['user_id' => self::OWNER, 'role' => 'ROLE_GONE']);
    $this->seedTag($connection, self::STRAY_TAG, self::OWNER, self::MISSING);
    $connection->insert('image_to_tag', ['image_id' => self::MISSING, 'tag_id' => self::TAG]);
    $connection->insert('image_to_tag', ['image_id' => self::IMAGE, 'tag_id' => self::MISSING]);
    $this->seedItem($connection, self::ORPHAN_ITEM, self::MISSING, self::IMAGE);
    $this->seedComment($connection, self::COMMENT_WITHOUT_IMAGE, self::MISSING, self::OWNER);
    $this->seedComment($connection, self::COMMENT_WITHOUT_USER, self::IMAGE, self::MISSING);
    $this->seedComment($connection, self::COMMENT_WITHOUT_PARENT, self::IMAGE, self::OWNER, self::MISSING);
    $this->seedBookmark($connection, self::BOOKMARK_WITHOUT_IMAGE, self::OWNER, self::MISSING);
    $this->seedBookmark($connection, self::BOOKMARK_WITHOUT_USER, self::MISSING, self::IMAGE);
    $this->seedNotification($connection, self::NOTIFICATION_WITHOUT_USER, self::MISSING, self::IMAGE);
    $this->seedNotification($connection, self::NOTIFICATION_WITHOUT_IMAGE, self::OWNER, self::MISSING);
    $this->seedNotification($connection, self::NOTIFICATION_WITHOUT_ACTOR, self::OWNER, self::IMAGE, self::MISSING);
    $this->seedNotification($connection, self::NOTIFICATION_WITHOUT_COMMENT, self::OWNER, self::IMAGE, self::OWNER, self::MISSING);
    $connection->insert('short_url', ['uuid' => self::ORPHAN_SHORT_URL, 'share_id' => self::MISSING, 'short_code' => 'orphan']);
  }

  /**
   * @return list<array{string, string}>
   */
  private function removed(): array {
    return [
      ['collection', self::ORPHAN_COLLECTION],
      ['tag', self::ORPHAN_TAG],
      ['user_to_role', self::MISSING . '/ROLE_USER'],
      ['user_to_role', self::OWNER . '/ROLE_GONE'],
      ['image_to_tag', self::MISSING . '/' . self::TAG],
      ['image_to_tag', self::IMAGE . '/' . self::MISSING],
      ['collection_item', self::ORPHAN_ITEM],
      ['comment', self::COMMENT_WITHOUT_IMAGE],
      ['comment', self::COMMENT_WITHOUT_USER],
      ['bookmark', self::BOOKMARK_WITHOUT_IMAGE],
      ['bookmark', self::BOOKMARK_WITHOUT_USER],
      ['notification', self::NOTIFICATION_WITHOUT_USER],
      ['notification', self::NOTIFICATION_WITHOUT_IMAGE],
      ['short_url', self::ORPHAN_SHORT_URL],
    ];
  }

  /**
   * @return list<array{string, string, string}>
   */
  private function cleared(): array {
    return [
      ['image', self::ORPHAN_IMAGE, 'user_id'],
      ['tag', self::STRAY_TAG, 'parent_id'],
      ['comment', self::COMMENT_WITHOUT_PARENT, 'referenced_comment_id'],
      ['notification', self::NOTIFICATION_WITHOUT_ACTOR, 'actor_id'],
      ['notification', self::NOTIFICATION_WITHOUT_COMMENT, 'related_comment_id'],
    ];
  }

  /**
   * @return array<string, list<string>>
   */
  private function columnsOf(Connection $connection): array {
    $columns = [];

    foreach (\array_keys(self::keys) as $table) {
      /** @var list<string> $names */
      $names = $connection->fetchFirstColumn('SELECT name FROM pragma_table_info(?)', [$table]);
      $columns[$table] = $names;
    }

    return $columns;
  }

  /**
   * @param array<string, list<string>> $before
   * @param array<string, list<string>> $after
   * @return array<string, list<string>>
   */
  private function shared(array $before, array $after): array {
    $shared = [];

    foreach ($before as $table => $names) {
      $shared[$table] = \array_values(\array_intersect($names, $after[$table]));
    }

    return $shared;
  }

  /**
   * @param array<string, array<string, array<string, mixed>>> $tables
   * @param array<string, list<string>> $columns
   * @return array<string, array<string, array<string, mixed>>>
   */
  private function only(array $tables, array $columns): array {
    $only = [];

    foreach ($tables as $table => $rows) {
      $names = \array_flip($columns[$table]);
      $only[$table] = \array_map(static fn (array $row): array => \array_intersect_key($row, $names), $rows);
    }

    return $only;
  }

  /**
   * @param array<string, list<string>> $columns
   * @return array<string, array<string, array<string, mixed>>>
   */
  private function tables(Connection $connection, array $columns): array {
    $tables = [];

    foreach (\array_intersect_key(self::keys, $columns) as $table => $key) {
      $rows = [];

      foreach ($connection->fetchAllAssociative(\sprintf('SELECT "%s" FROM "%s"', \implode('", "', $columns[$table]), $table)) as $row) {
        $id = \implode('/', \array_map(static function (string $column) use ($row): string {
          self::assertIsString($row[$column]);

          return $row[$column];
        }, $key));
        $rows[$id] = $row;
      }

      \ksort($rows);
      $tables[$table] = $rows;
    }

    return $tables;
  }
}
