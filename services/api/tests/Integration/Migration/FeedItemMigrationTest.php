<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1221')]
final class FeedItemMigrationTest extends KernelTestCase {
  use MigratesFromBaseline;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string NON_OWNER = '10000000-0000-4000-8000-000000000002';
  private const string IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string SECOND_IMAGE = '20000000-0000-4000-8000-000000000002';
  private const string THEIR_IMAGE = '20000000-0000-4000-8000-000000000003';
  private const string GUEST_IMAGE = '20000000-0000-4000-8000-000000000004';
  private const string COLLECTION = '40000000-0000-4000-8000-000000000001';
  private const string THEIR_COLLECTION = '40000000-0000-4000-8000-000000000002';
  private const string EMPTY_COLLECTION = '40000000-0000-4000-8000-000000000003';
  private const string ITEM = 'c0000000-0000-4000-8000-000000000001';
  private const string SECOND_ITEM = 'c0000000-0000-4000-8000-000000000002';
  private const string THEIR_IMAGE_ITEM = 'c0000000-0000-4000-8000-000000000003';
  private const string GUEST_IMAGE_ITEM = 'c0000000-0000-4000-8000-000000000004';
  private const string OTHER_ITEM = 'c0000000-0000-4000-8000-000000000005';
  private const string ORPHAN_ITEM = 'c0000000-0000-4000-8000-000000000006';
  private const string GROUP = '50000000-0000-4000-8000-000000000001';
  private const string GROUP_ITEM = 'c0000000-0000-4000-8000-000000000007';
  private const string SPARE_ITEM = 'c0000000-0000-4000-8000-000000000008';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  private const array items = [
    self::ITEM => [self::COLLECTION, self::IMAGE, 3.0, '2025-01-01 00:00:00'],
    self::SECOND_ITEM => [self::COLLECTION, self::SECOND_IMAGE, 1.0, '2025-02-02 00:00:00'],
    self::THEIR_IMAGE_ITEM => [self::COLLECTION, self::THEIR_IMAGE, 2.0, '2025-03-03 00:00:00'],
    self::GUEST_IMAGE_ITEM => [self::COLLECTION, self::GUEST_IMAGE, 1735689600.5, '2025-04-04 00:00:00'],
    self::OTHER_ITEM => [self::THEIR_COLLECTION, self::IMAGE, 1.5, '2025-05-05 00:00:00'],
    self::ORPHAN_ITEM => [self::COLLECTION, self::MISSING, 4.0, '2025-06-06 00:00:00'],
  ];

  private function upgraded(): Connection {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $this->seedUser($legacy, self::OWNER, 'owner');
    $this->seedUser($legacy, self::NON_OWNER, 'nonOwner');
    $this->seedImage($legacy, self::IMAGE, self::OWNER);
    $this->seedImage($legacy, self::SECOND_IMAGE, self::OWNER);
    $this->seedImage($legacy, self::THEIR_IMAGE, self::NON_OWNER);
    $this->seedImage($legacy, self::GUEST_IMAGE, null);
    $this->seedCollection($legacy, self::COLLECTION, self::OWNER);
    $this->seedCollection($legacy, self::THEIR_COLLECTION, self::NON_OWNER);
    $this->seedCollection($legacy, self::EMPTY_COLLECTION, self::OWNER);

    foreach (self::items as $id => [$collectionId, $imageId, $position, $addedAt]) {
      $legacy->insert('collection_item', [
        'uuid' => $id,
        'collection_id' => $collectionId,
        'item_id' => $imageId,
        'item_type' => 'image',
        'position' => $position,
        'added_at' => $addedAt,
      ]);
    }

    return $this->migrate();
  }

  private function withGroup(): Connection {
    $head = $this->upgraded();
    $head->insert('feed', ['uuid' => self::GROUP, 'type' => 'group', 'root_id' => self::COLLECTION, 'name' => 'Trip']);
    $head->insert('item', $this->row(['uuid' => self::GROUP_ITEM, 'resource_id' => null, 'group_id' => self::GROUP]));
    $head->executeStatement('UPDATE item SET feed_id = ? WHERE uuid = ?', [self::GROUP, self::ITEM]);

    return $head;
  }

  /**
   * @param array<string, mixed> $changes
   * @return array<string, mixed>
   */
  private function row(array $changes): array {
    return $changes + [
      'uuid' => self::SPARE_ITEM,
      'feed_id' => self::COLLECTION,
      'root_id' => self::COLLECTION,
      'resource_id' => null,
      'group_id' => null,
      'position' => 9.0,
      'added_by' => self::OWNER,
      'added_at' => '2025-01-01 00:00:00',
    ];
  }

  /**
   * @return list<mixed>
   */
  private function itemIds(Connection $head): array {
    return $head->fetchFirstColumn('SELECT uuid FROM item ORDER BY uuid');
  }

  #[Test]
  public function everyLegacyItemMovesWithItsFactsAndTheCollectionOwnerAsAdder(): void {
    $head = $this->upgraded();
    $owners = [self::COLLECTION => self::OWNER, self::THEIR_COLLECTION => self::NON_OWNER];
    $expected = [];

    foreach (self::items as $id => [$collectionId, $imageId, $position, $addedAt]) {
      if ($id === self::ORPHAN_ITEM) {
        continue;
      }

      $expected[] = [
        'uuid' => $id,
        'feed_id' => $collectionId,
        'root_id' => $collectionId,
        'resource_id' => $imageId,
        'group_id' => null,
        'position' => $position,
        'added_by' => $owners[$collectionId],
        'added_at' => $addedAt,
      ];
    }

    self::assertEquals($expected, $head->fetchAllAssociative(
      'SELECT uuid, feed_id, root_id, resource_id, group_id, position, added_by, added_at FROM item ORDER BY uuid',
    ));
    self::assertSame([], $head->fetchAllAssociative('PRAGMA foreign_key_check'));
  }

  #[Test]
  public function everyCollectionGetsOneFeedAndTheLegacyTableIsGone(): void {
    $head = $this->upgraded();

    self::assertSame(
      [
        ['uuid' => self::COLLECTION, 'root_id' => null, 'name' => null],
        ['uuid' => self::THEIR_COLLECTION, 'root_id' => null, 'name' => null],
        ['uuid' => self::EMPTY_COLLECTION, 'root_id' => null, 'name' => null],
      ],
      $head->fetchAllAssociative("SELECT uuid, root_id, name FROM feed WHERE type = 'collection' ORDER BY uuid"),
    );
    self::assertSame([], $head->fetchFirstColumn("SELECT name FROM sqlite_master WHERE name = 'collection_item'"));
  }

  #[Test]
  public function theItemTableIsIndexedByFeedWithPositionAndWithTimeOfAdding(): void {
    $head = $this->upgraded();
    $indexes = \array_map(
      static fn (mixed $index): array => $head->fetchFirstColumn('SELECT name FROM pragma_index_info(?) ORDER BY seqno', [$index]),
      $head->fetchFirstColumn("SELECT name FROM pragma_index_list('item')"),
    );

    self::assertContains(['feed_id', 'position'], $indexes);
    self::assertContains(['feed_id', 'added_at'], $indexes);
  }

  /**
   * @param array<string, mixed> $changes
   */
  #[Test]
  #[TestWith([['resource_id' => null, 'group_id' => null]])]
  #[TestWith([['resource_id' => self::SECOND_IMAGE, 'group_id' => self::GROUP, 'root_id' => self::THEIR_COLLECTION]])]
  public function anItemHoldsExactlyOneOfAResourceAndAGroup(array $changes): void {
    $head = $this->upgraded();
    $head->insert('feed', ['uuid' => self::GROUP, 'type' => 'group', 'root_id' => self::COLLECTION, 'name' => 'Trip']);

    $this->expectException(\Doctrine\DBAL\Exception::class);
    $this->expectExceptionMessage('CHECK constraint failed');

    $head->insert('item', $this->row($changes));
  }

  /**
   * @param array<string, mixed> $changes
   */
  #[Test]
  #[TestWith([['resource_id' => self::SECOND_IMAGE]])]
  #[TestWith([['resource_id' => self::SECOND_IMAGE, 'feed_id' => self::GROUP]])]
  #[TestWith([['resource_id' => self::IMAGE]])]
  #[TestWith([['group_id' => self::GROUP]])]
  public function aResourceSitsOnceUnderARootAndAGroupHasOneItem(array $changes): void {
    $head = $this->withGroup();

    $this->expectException(UniqueConstraintViolationException::class);

    $head->insert('item', $this->row($changes));
  }

  /**
   * @param array<string, mixed> $changes
   */
  #[Test]
  #[TestWith([['resource_id' => self::MISSING]])]
  #[TestWith([['group_id' => self::MISSING]])]
  #[TestWith([['resource_id' => self::THEIR_IMAGE, 'root_id' => self::EMPTY_COLLECTION, 'feed_id' => self::MISSING]])]
  #[TestWith([['resource_id' => self::THEIR_IMAGE, 'root_id' => self::MISSING, 'feed_id' => self::EMPTY_COLLECTION]])]
  #[TestWith([['resource_id' => self::THEIR_IMAGE, 'root_id' => self::EMPTY_COLLECTION, 'feed_id' => self::EMPTY_COLLECTION, 'added_by' => self::MISSING]])]
  public function anItemPointsOnlyAtRowsThatExist(array $changes): void {
    $head = $this->upgraded();

    $this->expectException(ForeignKeyConstraintViolationException::class);

    $head->insert('item', $this->row($changes));
  }

  #[Test]
  public function aFeedPointsOnlyAtARootThatExists(): void {
    $head = $this->upgraded();

    $this->expectException(ForeignKeyConstraintViolationException::class);

    $head->insert('feed', ['uuid' => self::GROUP, 'type' => 'group', 'root_id' => self::MISSING, 'name' => 'Trip']);
  }

  #[Test]
  public function deletingAResourceDeletesItsItems(): void {
    $head = $this->withGroup();

    $head->executeStatement('DELETE FROM resource WHERE uuid = ?', [self::IMAGE]);

    self::assertSame(
      [self::SECOND_ITEM, self::THEIR_IMAGE_ITEM, self::GUEST_IMAGE_ITEM, self::GROUP_ITEM],
      $this->itemIds($head),
    );
  }

  #[Test]
  public function deletingARootFeedDeletesItsGroupsAndItems(): void {
    $head = $this->withGroup();

    $head->executeStatement('DELETE FROM feed WHERE uuid = ?', [self::COLLECTION]);

    self::assertSame([self::OTHER_ITEM], $this->itemIds($head));
    self::assertSame([], $head->fetchFirstColumn('SELECT uuid FROM feed WHERE uuid = ?', [self::GROUP]));
  }

  #[Test]
  public function deletingAGroupFeedDeletesItsItemAndItsMembers(): void {
    $head = $this->withGroup();

    $head->executeStatement('DELETE FROM feed WHERE uuid = ?', [self::GROUP]);

    self::assertSame(
      [self::SECOND_ITEM, self::THEIR_IMAGE_ITEM, self::GUEST_IMAGE_ITEM, self::OTHER_ITEM],
      $this->itemIds($head),
    );
  }
}
