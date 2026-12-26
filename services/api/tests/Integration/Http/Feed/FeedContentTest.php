<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1221')]
final class FeedContentTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;

  private const int SEVERAL_PAGES = 55;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $collection = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('feed-content-owner@local.test', 'feedcontentowner', self::PASSWORD);
    $this->createUser('feed-content-non-owner@local.test', 'feedcontentnonowner', self::PASSWORD);
    $this->ownerToken = $this->login('feedcontentowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('feedcontentnonowner', self::PASSWORD);
    $this->collection = $this->createCollection($this->ownerToken);
  }

  private function image(): string {
    return $this->uploadImage($this->ownerToken, false);
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function feedsOf(string $collectionId): array {
    return $this->database()->fetchAllAssociative(
      'SELECT type, root_id, name FROM feed WHERE uuid = ? OR root_id = ? ORDER BY type',
      [$collectionId, $collectionId],
    );
  }

  #[Test]
  public function aNewCollectionHasItsOwnFeedUnderTheSameId(): void {
    self::assertSame([['type' => 'collection', 'root_id' => null, 'name' => null]], $this->feedsOf($this->collection));
  }

  #[Test]
  public function deletingACollectionLeavesNoFeedAndNoItemAndKeepsTheMedia(): void {
    [$grouped, $loose] = [$this->image(), $this->image()];
    $this->added($this->ownerToken, $this->collection, $grouped, $loose);
    $this->putIntoGroup($this->seedGroup($this->collection), $this->collection, $grouped);
    self::assertCount(2, $this->feedsOf($this->collection));

    $this->assertSucceeded($this->sendJson('DELETE', \sprintf('/api/collections/%s', $this->collection), $this->ownerToken));

    self::assertSame([], $this->feedsOf($this->collection));
    self::assertSame([], $this->everyItem());
    self::assertSame(1, $this->countRowsByColumn('media', 'uuid', $grouped));
    self::assertSame(1, $this->countRowsByColumn('media', 'uuid', $loose));
  }

  #[Test]
  public function deletingAnImageRemovesItFromEveryCollection(): void {
    [$deleted, $kept] = [$this->image(), $this->image()];
    $other = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, $this->collection, $deleted, $kept);
    $this->added($this->ownerToken, $other, $deleted, $kept);
    $this->database();

    $this->assertSucceeded($this->apiRequest('DELETE', \sprintf('/api/media/%s', $deleted), $this->ownerToken));

    self::assertSame([$kept], $this->listed($this->collection));
    self::assertSame([$kept], $this->listed($other));
  }

  #[Test]
  public function deletingACollectionWithItsImagesKeepsWhatTheUserMayNotDelete(): void {
    $mine = [];

    for ($count = 0; $count < self::SEVERAL_PAGES; $count++) {
      $mine[] = $this->image();
    }

    $theirs = $this->uploadImage($this->nonOwnerToken, false);
    $this->added($this->ownerToken, $this->collection, ...$mine);
    $this->seedCollectionItem($this->collection, $theirs);
    $this->putIntoGroup($this->seedGroup($this->collection), $this->collection, $mine[0]);
    $this->database();

    $this->assertSucceeded($this->sendJson('DELETE', \sprintf('/api/collections/%s', $this->collection), $this->ownerToken, [
            'deleteImages' => true,
    ]));

    self::assertSame([$theirs], $this->database()->fetchFirstColumn('SELECT uuid FROM media'));
    self::assertSame([], $this->everyItem());
    self::assertSame([], $this->feedsOf($this->collection));
  }

  #[Test]
  public function theCountCoverAndZipIncludeTheMediaOfGroups(): void {
    [$first, $second, $third] = [$this->image(), $this->image(), $this->image()];
    $this->added($this->ownerToken, $this->collection, $first, $second, $third);
    $this->putIntoGroup($this->seedGroup($this->collection), $this->collection, $second);
    $this->database();

    self::assertSame(3, $this->rows('/api/collections', $this->ownerToken)[0]['collection']['itemCount'] ?? null);
    self::assertSame($this->fileNames($first, $second, $third), $this->zippedFiles($this->ownerToken, $this->collection));
    $cover = $this->coverOf($this->ownerToken, $this->collection);
    self::assertSame($this->coverInOrder($this->ownerToken, $first, $second, $third), $cover);
  }

  #[Test]
  public function theCoverAndZipFollowEveryChangeOfTheItems(): void {
    [$first, $second, $third] = [$this->image(), $this->image(), $this->image()];
    $this->added($this->ownerToken, $this->collection, $first);
    $single = $this->coverOf($this->ownerToken, $this->collection);

    $this->added($this->ownerToken, $this->collection, $second, $third);
    $filled = $this->coverOf($this->ownerToken, $this->collection);
    self::assertNotSame($single, $filled);

    $this->assertSucceeded($this->moveItem(
      $this->ownerToken,
      $this->collection,
      $this->itemOf($this->collection, $first),
      ['before' => $this->itemOf($this->collection, $third)],
    ));
    $moved = $this->coverOf($this->ownerToken, $this->collection);
    self::assertNotSame($filled, $moved);
    self::assertSame($this->fileNames($second, $third, $first), $this->zippedFiles($this->ownerToken, $this->collection));
    self::assertSame($this->coverInOrder($this->ownerToken, $second, $third, $first), $moved);

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, $this->collection, [$third]));
    self::assertNotSame($moved, $this->coverOf($this->ownerToken, $this->collection));
    self::assertSame($this->fileNames($second, $first), $this->zippedFiles($this->ownerToken, $this->collection));
  }
}
