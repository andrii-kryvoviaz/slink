<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1716')]
final class ExploreMigrationTest extends KernelTestCase {
  use SeedsExplore;

  #[Test]
  #[TestWith([false])]
  #[TestWith([true])]
  public function everyPublicImageGetsOneExploreItemInItsOldPlace(bool $restricted): void {
    $this->seedLegacy($restricted);

    $head = $this->migrate();

    self::assertCount(1, $this->exploreFeeds($head));
    self::assertSame(
      [
        $this->itemOf(self::THEIR_IMAGE),
        $this->itemOf(self::PUBLIC_IMAGE),
        $this->itemOf(self::GUEST_IMAGE),
      ],
      $this->exploreItems($head),
    );
    self::assertSame([], $head->fetchAllAssociative('PRAGMA foreign_key_check'));
  }

  #[Test]
  public function theFlagIsGoneAndCollectionsKeepTheirItems(): void {
    $this->seedLegacy();

    $head = $this->migrate();

    self::assertNotContains('is_public', $this->imageColumns($head));
    self::assertCount(\count(self::images), $head->fetchFirstColumn('SELECT uuid FROM media'));
    self::assertSame([self::PUBLIC_IMAGE, self::PRIVATE_IMAGE], $this->collected($head));
  }

  #[Test]
  public function anEmptyDatabaseHasOneExploreFeedWithoutARootOrAResource(): void {
    $this->start(Baseline::empty());

    $head = $this->migrate();

    $feeds = $this->exploreFeeds($head);
    self::assertCount(1, $feeds);
    self::assertNull($feeds[0]['root_id']);
    self::assertSame([], $head->fetchFirstColumn('SELECT uuid FROM resource'));
  }

  #[Test]
  public function aSecondExploreFeedIsRefusedAndOtherFeedsAreNot(): void {
    $this->seedLegacy();
    $head = $this->migrate();
    self::assertCount(1, $this->exploreFeeds($head));

    foreach (['50000000-0000-4000-8000-000000000001', '50000000-0000-4000-8000-000000000002'] as $group) {
      $head->insert('feed', ['uuid' => $group, 'type' => 'group', 'root_id' => self::COLLECTION, 'name' => 'Trip']);
    }

    $this->expectException(UniqueConstraintViolationException::class);

    $head->insert('feed', ['uuid' => '50000000-0000-4000-8000-000000000003', 'type' => 'explore']);
  }

  #[Test]
  #[TestWith([false])]
  #[TestWith([true])]
  public function rollingBackRebuildsTheFlagFromTheItemsAndLeavesOnlyCollectionFeeds(bool $restricted): void {
    $legacy = $this->seedLegacy($restricted);
    $version = $this->migrateUntilExplore();
    $this->publishPrivateAndHidePublic($legacy);

    $previous = $this->rollBack($version);

    self::assertEquals(
      [self::PUBLIC_IMAGE => 0, self::PRIVATE_IMAGE => 1, self::GUEST_IMAGE => 1, self::THEIR_IMAGE => 1],
      $previous->fetchAllKeyValue('SELECT uuid, is_public FROM image ORDER BY uuid'),
    );
    self::assertSame([self::COLLECTION], $previous->fetchFirstColumn('SELECT uuid FROM feed'));
    self::assertSame(['c0000000-0000-4000-8000-000000000001', 'c0000000-0000-4000-8000-000000000002'], $previous->fetchFirstColumn('SELECT uuid FROM item ORDER BY uuid'));
    self::assertSame([self::COLLECTION], $previous->fetchFirstColumn('SELECT uuid FROM collection'));
    self::assertSame([], $previous->fetchAllAssociative('PRAGMA foreign_key_check'));
    self::assertEquals(
      $this->shape($this->beforeExplore['image']),
      $this->shape(new SchemaSnapshot()->capture($previous)['image']),
    );
  }

  private function publishPrivateAndHidePublic(Connection $head): void {
    $head->executeStatement(
      "DELETE FROM item WHERE resource_id = ? AND root_id = (SELECT uuid FROM feed WHERE type = 'explore')",
      [self::PUBLIC_IMAGE],
    );
    $head->executeStatement(
      <<<'SQL'
        INSERT INTO item (uuid, feed_id, root_id, resource_id, position, added_by, added_at)
        SELECT 'c0000000-0000-4000-8000-000000000009', uuid, uuid, ?, 1.0, ?, '2026-01-01 00:00:00' FROM feed WHERE type = 'explore'
        SQL,
      [self::PRIVATE_IMAGE, self::OWNER],
    );
  }

  /**
   * @param array<string, array<string, mixed>> $table
   * @return array<string, mixed>
   */
  private function shape(array $table): array {
    $indexes = \array_keys($table['indexes']);
    \sort($indexes);

    return [
      'columns' => \array_map(
        static fn (mixed $column): array => \is_array($column) ? \array_diff_key($column, ['default' => null]) : [],
        $table['columns'],
      ),
      'indexes' => $indexes,
      'foreignKeys' => $table['foreignKeys'],
    ];
  }

  /**
   * @return array<string, ?string>
   */
  private function itemOf(string $imageId): array {
    return [
      'resource_id' => $imageId,
      'group_id' => null,
      'added_by' => self::images[$imageId]['owner'],
      'added_at' => self::images[$imageId]['createdAt'],
    ];
  }

  /**
   * @return list<mixed>
   */
  private function imageColumns(Connection $connection): array {
    return $connection->fetchFirstColumn("SELECT name FROM pragma_table_info('media')");
  }

  /**
   * @return list<mixed>
   */
  private function collected(Connection $connection): array {
    return $connection->fetchFirstColumn('SELECT resource_id FROM item WHERE root_id = ? ORDER BY resource_id', [self::COLLECTION]);
  }
}
