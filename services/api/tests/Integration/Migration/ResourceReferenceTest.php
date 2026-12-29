<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1219')]
final class ResourceReferenceTest extends KernelTestCase {
  use MigratesFromBaseline;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string NON_OWNER = '10000000-0000-4000-8000-000000000002';
  private const string IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string OTHER_IMAGE = '20000000-0000-4000-8000-000000000002';
  private const string BOOKMARK = '90000000-0000-4000-8000-000000000001';
  private const string OTHER_BOOKMARK = '90000000-0000-4000-8000-000000000002';
  private const string ROOT = '60000000-0000-4000-8000-000000000001';
  private const string REPLY = '60000000-0000-4000-8000-000000000002';
  private const string OTHER_COMMENT = '60000000-0000-4000-8000-000000000003';
  private const string COMMENTED = 'a0000000-0000-4000-8000-000000000001';
  private const string REPLIED = 'a0000000-0000-4000-8000-000000000002';
  private const string BOOKMARKED = 'a0000000-0000-4000-8000-000000000003';
  private const string OTHER_NOTIFICATION = 'a0000000-0000-4000-8000-000000000004';

  private const array references = [
    'bookmark' => 'image_id',
    'comment' => 'image_id',
    'notification' => 'reference_id',
  ];

  #[Test]
  public function everyLegacyRowKeepsItsFieldsAndPointsAtTheResourceOfItsImage(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $this->seedLegacyRows($legacy);
    $expected = [];

    foreach (self::references as $table => $column) {
      $expected[$table] = \array_map(
        fn (array $row): array => $this->renamed($row, $column),
        $this->rows($legacy, $table),
      );
    }

    $head = $this->migrate();

    foreach (self::references as $table => $column) {
      $actual = $this->rows($head, $table);
      self::assertCount(\count($expected[$table]), $actual, $table);

      foreach ($expected[$table] as $position => $row) {
        self::assertEquals($row, \array_intersect_key($actual[$position], $row), $table);
      }

      self::assertNotContains($column, $this->columns($head, $table), $table);
    }

    self::assertSame([], $head->fetchAllAssociative('PRAGMA foreign_key_check'));
  }

  #[Test]
  public function theResourceKeyCascadesAndEveryOtherForeignKeyStays(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $expected = [];

    foreach (self::references as $table => $column) {
      $expected[$table] = $this->keys($legacy, $table, $column);
      self::assertNotSame([], $expected[$table], $table);
    }

    $head = $this->migrate();

    foreach (self::references as $table => $column) {
      self::assertSame($expected[$table], $this->keys($head, $table, 'resource_id'), $table);
      self::assertSame(
        [['from' => 'resource_id', 'table' => 'resource', 'to' => 'uuid', 'on_delete' => 'CASCADE']],
        $head->fetchAllAssociative(
          'SELECT "from", "table", "to", on_delete FROM pragma_foreign_key_list(?) WHERE "from" = \'resource_id\'',
          [$table],
        ),
        $table,
      );
    }
  }

  #[Test]
  public function everyLegacyIndexCoversTheResourceColumnAfterwards(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $expected = [];

    foreach (self::references as $table => $column) {
      $expected[$table] = \array_map(
        static fn (array $index): array => [
          'unique' => $index['unique'],
          'columns' => \array_map(static fn (string $name): string => $name === $column ? 'resource_id' : $name, $index['columns']),
        ],
        $this->indexes($legacy, $table),
      );
    }

    $head = $this->migrate();

    foreach ($expected as $table => $indexes) {
      $actual = $this->indexes($head, $table);

      foreach ($indexes as $index) {
        $covering = \array_filter(
          $actual,
          static fn (array $candidate): bool => \array_slice($candidate['columns'], 0, \count($index['columns'])) === $index['columns']
            && (!$index['unique'] || ($candidate['unique'] && $candidate['columns'] === $index['columns'])),
        );

        self::assertNotSame([], $covering, $table . ': ' . \implode(', ', $index['columns']));
      }
    }

    self::assertContains(['unique' => true, 'columns' => ['user_id', 'resource_id']], $this->indexes($head, 'bookmark'));
    self::assertContains(['unique' => false, 'columns' => ['resource_id', 'created_at']], $this->indexes($head, 'comment'));
  }

  #[Test]
  public function aSecondBookmarkOfOneResourceByOneUserIsRefused(): void {
    $this->seedLegacyRows($this->start(Baseline::release('v1.14.8')));
    $head = $this->migrate();

    try {
      $head->insert('bookmark', [
        'uuid' => '90000000-0000-4000-8000-000000000009',
        'user_id' => self::NON_OWNER,
        'resource_id' => self::IMAGE,
        'created_at' => self::seededAt,
      ]);
      self::fail('A second bookmark of one resource was stored.');
    } catch (UniqueConstraintViolationException) {
      self::assertSame(
        [self::BOOKMARK, self::OTHER_BOOKMARK],
        $head->fetchFirstColumn('SELECT uuid FROM bookmark ORDER BY uuid'),
      );
    }
  }

  #[Test]
  public function deletingAResourceRemovesItsBookmarksCommentsRepliesAndNotifications(): void {
    $this->seedLegacyRows($this->start(Baseline::release('v1.14.8')));
    $head = $this->migrate();
    $head->executeStatement('PRAGMA foreign_keys = ON');

    $head->delete('resource', ['uuid' => self::IMAGE]);

    self::assertSame([self::OTHER_BOOKMARK], $head->fetchFirstColumn('SELECT uuid FROM bookmark'));
    self::assertSame([self::OTHER_COMMENT], $head->fetchFirstColumn('SELECT uuid FROM comment'));
    self::assertSame([self::OTHER_NOTIFICATION], $head->fetchFirstColumn('SELECT uuid FROM notification'));
  }

  private function seedLegacyRows(Connection $connection): void {
    $this->seedUser($connection, self::OWNER, 'owner');
    $this->seedUser($connection, self::NON_OWNER, 'nonowner');
    $this->seedImage($connection, self::IMAGE, self::OWNER);
    $this->seedImage($connection, self::OTHER_IMAGE, self::OWNER);

    $this->seedBookmark($connection, self::BOOKMARK, self::NON_OWNER, self::IMAGE);
    $this->seedBookmark($connection, self::OTHER_BOOKMARK, self::NON_OWNER, self::OTHER_IMAGE);

    $this->seedComment($connection, self::ROOT, self::IMAGE, self::NON_OWNER);
    $this->seedComment($connection, self::REPLY, self::IMAGE, self::OWNER, self::ROOT);
    $this->seedComment($connection, self::OTHER_COMMENT, self::OTHER_IMAGE, self::NON_OWNER);
    $connection->update('comment', ['updated_at' => '2025-02-02 02:02:02'], ['uuid' => self::ROOT]);
    $connection->update('comment', ['deleted_at' => '2025-03-03 03:03:03'], ['uuid' => self::REPLY]);

    $this->seedNotification($connection, self::COMMENTED, self::OWNER, self::IMAGE, self::NON_OWNER, self::ROOT);
    $this->seedNotification($connection, self::REPLIED, self::NON_OWNER, self::IMAGE, self::OWNER, self::REPLY);
    $this->seedNotification($connection, self::BOOKMARKED, self::OWNER, self::IMAGE, self::NON_OWNER);
    $this->seedNotification($connection, self::OTHER_NOTIFICATION, self::OWNER, self::OTHER_IMAGE, self::NON_OWNER);
    $connection->update('notification', ['type' => 'comment_reply', 'is_read' => 1, 'read_at' => '2025-04-04 04:04:04'], ['uuid' => self::REPLIED]);
    $connection->update('notification', ['type' => 'added_to_bookmarks'], ['uuid' => self::BOOKMARKED]);
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function rows(Connection $connection, string $table): array {
    return $connection->fetchAllAssociative(\sprintf('SELECT * FROM "%s" ORDER BY uuid', $table));
  }

  /**
   * @param array<string, mixed> $row
   * @return array<string, mixed>
   */
  private function renamed(array $row, string $column): array {
    $row['resource_id'] = $row[$column];
    unset($row[$column]);

    return $row;
  }

  /**
   * @return list<mixed>
   */
  private function columns(Connection $connection, string $table): array {
    return $connection->fetchFirstColumn('SELECT name FROM pragma_table_info(?)', [$table]);
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function keys(Connection $connection, string $table, string $without): array {
    return $connection->fetchAllAssociative(
      'SELECT "from", "table", "to", on_delete FROM pragma_foreign_key_list(?) WHERE "from" <> ? ORDER BY "from"',
      [$table, $without],
    );
  }

  /**
   * @return list<array{unique: bool, columns: list<string>}>
   */
  private function indexes(Connection $connection, string $table): array {
    /** @var list<array{name: string, is_unique: int|string}> $rows */
    $rows = $connection->fetchAllAssociative('SELECT name, "unique" AS is_unique FROM pragma_index_list(?) ORDER BY name', [$table]);
    $indexes = [];

    foreach ($rows as $row) {
      /** @var list<string> $columns */
      $columns = $connection->fetchFirstColumn('SELECT name FROM pragma_index_info(?) ORDER BY seqno', [$row['name']]);
      $indexes[] = ['unique' => (bool) $row['is_unique'], 'columns' => $columns];
    }

    return $indexes;
  }
}
