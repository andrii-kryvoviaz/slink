<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1221')]
final class FeedItemsTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;

  private string $ownerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $collection = '';

  protected function setUp(): void {
    parent::setUp();

    $this->ownerId = $this->createUser('feed-owner@local.test', 'feedowner', self::PASSWORD);
    $this->createUser('feed-non-owner@local.test', 'feednonowner', self::PASSWORD);
    $this->ownerToken = $this->login('feedowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('feednonowner', self::PASSWORD);
    $this->collection = $this->createCollection($this->ownerToken);
  }

  private function image(): string {
    return $this->uploadImage($this->ownerToken, false);
  }

  #[Test]
  public function oneCallAddsThreeImagesWithPositionsRisingInListOrder(): void {
    [$first, $second, $third] = [$this->image(), $this->image(), $this->image()];

    $this->added($this->ownerToken, $this->collection, $first, $second, $third);

    $items = $this->items($this->collection);
    self::assertSame([$third, $second, $first], \array_column($items, 'resource_id'));
    self::assertCount(3, \array_unique(\array_column($items, 'position'), SORT_REGULAR));

    foreach ($items as $item) {
      self::assertSame($this->collection, $item['feed_id']);
      self::assertNull($item['group_id']);
      self::assertSame($this->ownerId, $item['added_by']);
    }
  }

  #[Test]
  public function addingAHeldImageAgainChangesNothingAndTheRestIsAdded(): void {
    [$held, $new] = [$this->image(), $this->image()];
    $this->added($this->ownerToken, $this->collection, $held);
    $before = $this->items($this->collection);

    $this->added($this->ownerToken, $this->collection, $held);
    self::assertSame($before, $this->items($this->collection));

    $this->added($this->ownerToken, $this->collection, $held, $new);
    self::assertSame([$new, $held], $this->listed($this->collection));
    self::assertSame($before[0], $this->items($this->collection)[1]);
  }

  #[Test]
  public function anImageListedTwiceInOneCallIsAddedOnce(): void {
    $image = $this->image();

    $this->added($this->ownerToken, $this->collection, $image, $image);

    self::assertSame([$image], $this->listed($this->collection));
  }

  #[Test]
  public function addingAnImageThatSitsInAGroupChangesNothing(): void {
    $image = $this->image();
    $this->added($this->ownerToken, $this->collection, $image);
    $this->putIntoGroup($this->seedGroup($this->collection), $this->collection, $image);
    $before = $this->everyItem();

    $this->added($this->ownerToken, $this->collection, $image);

    self::assertSame($before, $this->everyItem());
  }

  /**
   * @param list<string> $entries
   */
  #[Test]
  #[TestWith([['theirs'], 403])]
  #[TestWith([['mine', 'theirs'], 403])]
  #[TestWith([['theirCollection'], 403])]
  #[TestWith([['itself'], 400])]
  #[TestWith([['collection'], 400])]
  #[TestWith([['mine', 'collection'], 400])]
  #[TestWith([[], 400])]
  public function aRefusedAddWritesNothing(array $entries, int $status): void {
    $this->added($this->ownerToken, $this->collection, $this->image());
    $resources = [
      'mine' => $this->image(),
      'theirs' => $this->uploadImage($this->nonOwnerToken, false),
      'itself' => $this->collection,
      'collection' => $this->createCollection($this->ownerToken),
      'theirCollection' => $this->createCollection($this->nonOwnerToken),
    ];
    $before = $this->everyItem();

    self::assertSame($status, $this->addToFeed(
      $this->ownerToken,
      $this->collection,
      \array_map(static fn (string $entry): string => $resources[$entry], $entries),
    ));
    self::assertSame($before, $this->everyItem());
  }

  /**
   * @param list<string> $entries
   * @param list<string> $processed
   * @param list<string> $failed
   * @param list<string> $listed
   */
  #[Test]
  #[TestWith(['POST', 201, ['unknown'], [], ['unknown'], ['held']])]
  #[TestWith(['POST', 201, ['loose', 'unknown', 'held'], ['loose', 'held'], ['unknown'], ['loose', 'held']])]
  #[TestWith(['DELETE', 200, ['unknown'], [], ['unknown'], ['held']])]
  #[TestWith(['DELETE', 200, ['held', 'unknown'], ['held'], ['unknown'], []])]
  #[TestWith(['DELETE', 200, ['loose'], ['loose'], [], ['held']])]
  #[TestWith(['DELETE', 200, ['held', 'loose'], ['held', 'loose'], [], []])]
  #[TestWith(['DELETE', 200, ['held', 'theirs'], ['held', 'theirs'], [], []])]
  public function eachResourceIsAnsweredForItself(
    string $method,
    int $status,
    array $entries,
    array $processed,
    array $failed,
    array $listed,
  ): void {
    $resources = [
      'held' => $this->image(),
      'loose' => $this->image(),
      'theirs' => $this->uploadImage($this->nonOwnerToken, false),
      'unknown' => self::UNKNOWN_ID,
    ];
    $this->added($this->ownerToken, $this->collection, $resources['held']);
    $pick = static fn (array $names): array => \array_map(static fn (string $name): string => $resources[$name], $names);
    $this->database();

    self::assertSame($status, $this->sendJson($method, \sprintf('/api/feeds/%s/items', $this->collection), $this->ownerToken, [
      'resourceIds' => $pick($entries),
    ]));
    self::assertSame([
      'processed' => $pick($processed),
      'failed' => \array_map(static fn (string $id): array => ['id' => $id, 'reason' => 'Resource not found'], $pick($failed)),
    ], $this->responsePayload());
    self::assertSame($pick($listed), $this->listed($this->collection));
  }

  #[Test]
  #[TestWith(['nonOwner', 403])]
  #[TestWith(['guest', 401])]
  public function onlyTheOwnerAddsToOrRemovesFromACollection(string $actor, int $status): void {
    $held = $this->image();
    $this->added($this->ownerToken, $this->collection, $held);
    $theirs = $this->uploadImage($this->nonOwnerToken, false);
    $token = ['nonOwner' => $this->nonOwnerToken, 'guest' => null][$actor];
    $before = $this->everyItem();

    self::assertSame($status, $this->addToFeed($token, $this->collection, [$theirs]));
    self::assertSame($status, $this->removeFromFeed($token, $this->collection, [$held]));
    self::assertSame($before, $this->everyItem());
  }

  #[Test]
  public function oneCallRemovesThreeImagesAndKeepsTheMedia(): void {
    $removed = [$this->image(), $this->image(), $this->image()];
    $kept = $this->image();
    $this->added($this->ownerToken, $this->collection, $kept, ...$removed);

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, $this->collection, $removed));

    self::assertSame([$kept], $this->listed($this->collection));

    foreach ($removed as $imageId) {
      self::assertSame(1, $this->countRowsByColumn('image', 'uuid', $imageId));
      self::assertSame(1, $this->countRowsByColumn('resource', 'uuid', $imageId));
    }
  }

  #[Test]
  public function anEmptyRemovalRemovesNothing(): void {
    $this->added($this->ownerToken, $this->collection, $this->image());
    $before = $this->everyItem();

    self::assertSame(400, $this->removeFromFeed($this->ownerToken, $this->collection, []));
    self::assertSame($before, $this->everyItem());
  }

  #[Test]
  public function theOwnerRemovesAnotherUsersImageFromTheirCollection(): void {
    $theirs = $this->uploadImage($this->nonOwnerToken, false);
    $this->seedCollectionItem($this->collection, $theirs);

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, $this->collection, [$theirs]));

    self::assertSame([], $this->listed($this->collection));
    self::assertSame(1, $this->countRowsByColumn('image', 'uuid', $theirs));
  }

  #[Test]
  public function removalReachesAnImageInsideAGroup(): void {
    [$grouped, $loose] = [$this->image(), $this->image()];
    $this->added($this->ownerToken, $this->collection, $grouped, $loose);
    $group = $this->seedGroup($this->collection);
    $this->putIntoGroup($group, $this->collection, $grouped);

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, $this->collection, [$grouped]));

    self::assertSame(0, $this->countRowsByColumn('item', 'resource_id', $grouped));
    self::assertSame(1, $this->countRowsByColumn('item', 'group_id', $group));
    self::assertSame(1, $this->countRowsByColumn('item', 'resource_id', $loose));
  }

  #[Test]
  public function theOldItemRoutesWriteAndRemoveTheSameItems(): void {
    $image = $this->image();
    $path = \sprintf('/api/collection/%s/items/%s', $this->collection, $image);

    $this->assertSucceeded($this->sendJson('POST', $path, $this->ownerToken));
    $items = $this->items($this->collection);
    self::assertSame([$image], \array_column($items, 'resource_id'));
    self::assertSame($this->collection, $items[0]['feed_id']);
    self::assertSame($this->ownerId, $items[0]['added_by']);

    $this->assertSucceeded($this->sendJson('DELETE', $path, $this->ownerToken));
    self::assertSame([], $this->listed($this->collection));
  }

  #[Test]
  public function anUploadIntoACollectionRecordsTheUploaderAsAdder(): void {
    $this->assertSucceeded($this->uploadImageWithFields($this->ownerToken, ['collectionIds' => [$this->collection]]));
    $image = $this->extractId((string) $this->client->getResponse()->getContent());

    $items = $this->items($this->collection);
    self::assertSame([$image], \array_column($items, 'resource_id'));
    self::assertSame($this->collection, $items[0]['feed_id']);
    self::assertSame($this->ownerId, $items[0]['added_by']);
  }

  #[Test]
  public function aBatchReassignmentMovesTheItemToTheNewCollection(): void {
    $image = $this->image();
    $this->added($this->ownerToken, $this->collection, $image);
    $target = $this->createCollection($this->ownerToken);
    $this->database();

    $this->assertSucceeded($this->sendJson('PUT', '/api/images/batch', $this->ownerToken, [
      'assignments' => [$image => ['collectionIds' => [$target]]],
    ]));

    self::assertSame([], $this->listed($this->collection));
    self::assertSame([$image], $this->listed($target));
    self::assertSame($this->ownerId, $this->items($target)[0]['added_by']);
  }
}
