<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
final class CollectionListingTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesListing;

  private string $ownerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $collection = '';

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['requireAuthForCollectionShares' => false]);
    $this->ownerId = $this->createUser('collection-list-owner@local.test', 'collectionlistowner', self::PASSWORD);
    $this->createUser('collection-list-non-owner@local.test', 'collectionlistnonowner', self::PASSWORD);
    $this->ownerToken = $this->login('collectionlistowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('collectionlistnonowner', self::PASSWORD);
    $this->collection = $this->createCollection($this->ownerToken);
  }

  private function feed(string $feedId): string {
    return \sprintf('/api/feeds/%s/items', $feedId);
  }

  /**
   * @return list<string>
   */
  private function fill(int $count): array {
    $images = [];

    for ($index = 0; $index < $count; $index++) {
      $this->database();
      $images[] = $this->uploadImage($this->ownerToken, false);
      $this->added($this->ownerToken, $this->collection, $images[$index]);
    }

    return $images;
  }

  private function share(): string {
    $this->database();
    $shareId = $this->createCollectionShare($this->ownerToken, $this->collection);
    $this->publishShare($this->ownerToken, $shareId);

    return $shareId;
  }

  #[Test]
  public function aCollectionListsTheNewestAddedFirstAcrossPages(): void {
    [$first, $second, $third, $fourth, $fifth] = $this->fill(5);

    $pages = $this->pages($this->feed($this->collection) . '?limit=2', $this->ownerToken);

    self::assertSame([2, 2, 1], $this->sizes($pages));
    self::assertSame([$fifth, $fourth, $third, $second, $first], $this->resourceIds($this->flatten($pages)));
  }

  #[Test]
  public function aMovedItemIsListedAtItsNewPlace(): void {
    [$first, $second, $third, $fourth] = $this->fill(4);

    $this->assertSucceeded($this->moveItem(
      $this->ownerToken,
      $this->collection,
      $this->itemOf($this->collection, $second),
      ['before' => $this->itemOf($this->collection, $fourth)],
    ));

    self::assertSame(
      [$second, $fourth, $third, $first],
      $this->resourceIds($this->listing($this->feed($this->collection), $this->ownerToken)['data']),
    );
  }

  #[Test]
  public function itemsAtOnePositionArePagedWithoutGapsOrDuplicates(): void {
    $images = $this->fill(5);

    foreach ($images as $imageId) {
      $this->placeAt($this->itemOf($this->collection, $imageId), '1.0');
    }

    $pages = $this->pages($this->feed($this->collection) . '?limit=2', $this->ownerToken);

    self::assertEqualsCanonicalizing($images, $this->resourceIds($this->flatten($pages)));
    self::assertSame(
      $this->resourceIds($this->listing($this->feed($this->collection) . '?limit=10', $this->ownerToken)['data']),
      $this->resourceIds($this->flatten($pages)),
    );
  }

  #[Test]
  public function aCollectionItemCarriesTheImageAndItsViews(): void {
    [$imageId] = $this->fill(1);
    $this->setViews($imageId, 7);

    $items = $this->listing($this->feed($this->collection), $this->ownerToken)['data'];

    self::assertEqualsCanonicalizing(['id', 'position', 'addedAt', 'resource'], \array_keys($items[0]));
    self::assertSame($this->itemOf($this->collection, $imageId), $items[0]['id']);
    self::assertIsArray($items[0]['resource']);
    $this->assertImageResource(
      $items[0]['resource'],
      $imageId,
      $this->ownerId,
      false,
      \sprintf('/api/media/collection/%s/items/%s.png', $this->collection, $imageId),
    );
    self::assertSame(7, $items[0]['resource']['views']);
  }

  #[Test]
  public function aGroupIsListedAsAnItemAndItsFeedListsItsMedia(): void {
    [$grouped, $older, $newer] = $this->fill(3);
    $groupId = $this->seedGroup($this->collection);
    $this->putIntoGroup($groupId, $this->collection, $grouped);
    $this->share();

    $items = $this->listing($this->feed($this->collection), $this->ownerToken)['data'];

    self::assertCount(3, $items);
    self::assertSame([$newer, $older], $this->resourceIds(\array_slice($items, 0, 2)));
    self::assertEqualsCanonicalizing(['id', 'position', 'addedAt', 'group'], \array_keys($items[2]));
    self::assertEquals(['id' => $groupId, 'name' => 'Trip', 'itemCount' => 1], $items[2]['group']);

    foreach ([$this->ownerToken, $this->nonOwnerToken] as $token) {
      self::assertSame([$grouped], $this->resourceIds($this->listing($this->feed($groupId), $token)['data']));
    }
  }

  #[Test]
  public function aGroupOfAnUnsharedCollectionIsNotFoundForAnotherUser(): void {
    [$grouped] = $this->fill(1);
    $groupId = $this->seedGroup($this->collection);
    $this->putIntoGroup($groupId, $this->collection, $grouped);

    self::assertSame([$grouped], $this->resourceIds($this->listing($this->feed($groupId), $this->ownerToken)['data']));
    self::assertSame(404, $this->sendJson('GET', $this->feed($groupId), $this->nonOwnerToken));
  }

  #[Test]
  #[TestWith(['owner'])]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function theOwnerAndVisitorsOfThePublishedShareListTheItems(string $viewer): void {
    [$first, $second] = $this->fill(2);
    $this->share();
    $token = ['owner' => $this->ownerToken, 'nonOwner' => $this->nonOwnerToken, 'guest' => null][$viewer];

    self::assertSame([$second, $first], $this->resourceIds($this->listing($this->feed($this->collection), $token)['data']));
  }

  #[Test]
  #[TestWith(['nonOwner', 'unshared'])]
  #[TestWith(['guest', 'unshared'])]
  #[TestWith(['nonOwner', 'unpublished'])]
  #[TestWith(['guest', 'unpublished'])]
  public function othersGetNotFound(string $viewer, string $state): void {
    $this->fill(1);

    if ($state === 'unpublished') {
      $this->unpublishShare($this->ownerToken, $this->share());
    }

    $token = ['nonOwner' => $this->nonOwnerToken, 'guest' => null][$viewer];
    $this->database();

    self::assertSame(200, $this->sendJson('GET', $this->feed($this->collection), $this->ownerToken));
    $this->database();
    self::assertSame(404, $this->sendJson('GET', $this->feed($this->collection), $token));
  }

  #[Test]
  public function anUnknownFeedIsNotFoundWhileAnEmptyCollectionListsNothing(): void {
    $listing = $this->listing($this->feed($this->collection), $this->ownerToken);

    self::assertSame([], $listing['data']);
    self::assertArrayNotHasKey('next', $listing['meta']);
    self::assertSame(404, $this->sendJson('GET', $this->feed(self::UNKNOWN_ID), $this->ownerToken));
  }
}
