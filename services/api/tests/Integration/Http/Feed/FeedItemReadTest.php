<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Voter\AccessTestCase;

final class FeedItemReadTest extends AccessTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesGroups;
  use DrivesListing;

  private const string EXPLORE = 'explore';

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
    $this->allowGuests(true);
  }

  private function allowGuests(bool $allowed): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => $allowed, 'requireAuthForCollectionShares' => false]);
  }

  private function address(string $feedId, string $resourceId): string {
    return \sprintf('/api/feeds/%s/items/%s', $feedId, $resourceId);
  }

  private function answerOf(string $feedId, string $resourceId, ?string $token = null): int {
    $this->database();

    return $this->sendJson('GET', $this->address($feedId, $resourceId), $token);
  }

  private function shareCollection(): string {
    $this->database();
    $shareId = $this->createCollectionShare($this->ownerToken, $this->collection);
    $this->publishShare($this->ownerToken, $shareId);

    return $shareId;
  }

  #[Test]
  #[TestWith(['guest'])]
  #[TestWith(['nonOwner'])]
  public function anItemOfExploreIsReadAsTheListShowsIt(string $viewer): void {
    $image = $this->uploadImage($this->ownerToken, true);
    $collection = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, self::EXPLORE, $collection);
    $token = ['guest' => null, 'nonOwner' => $this->nonOwnerToken][$viewer];
    $rows = $this->listing('/api/feeds/explore/items', $token)['data'];
    self::assertEqualsCanonicalizing([$image, $collection], $this->resourceIds($rows));

    foreach ($rows as $row) {
      self::assertIsArray($row['resource']);
      self::assertSame(200, $this->answerOf(self::EXPLORE, $row['resource']['id'], $token));
      self::assertEquals($row['resource'], $this->responsePayload());
    }
  }

  #[Test]
  public function whatIsNotOnExploreIsNotFoundThereWhoeverAsks(): void {
    $image = $this->uploadImage($this->ownerToken, false);
    $collection = $this->createCollection($this->ownerToken);

    foreach ([$image, $collection, self::UNKNOWN_ID] as $resourceId) {
      foreach ([null, $this->nonOwnerToken, $this->ownerToken] as $token) {
        self::assertSame(404, $this->answerOf(self::EXPLORE, $resourceId, $token));
      }
    }
  }

  #[Test]
  public function aGuestReadsNoItemOfExploreWhileGuestViewingIsOff(): void {
    $image = $this->uploadImage($this->ownerToken, true);
    $this->allowGuests(false);

    foreach ([$image, self::UNKNOWN_ID] as $resourceId) {
      self::assertSame(401, $this->answerOf(self::EXPLORE, $resourceId));
    }

    self::assertSame(200, $this->answerOf(self::EXPLORE, $image, $this->nonOwnerToken));
  }

  #[Test]
  public function theOwnerReadsAnItemWithTheDetailOfTheImage(): void {
    $this->fillCollection();
    $image = $this->images['a'];
    $this->added($this->ownerToken, self::EXPLORE, $image);
    $this->database();
    $detail = $this->read('/api/media/' . $image, $this->ownerToken);
    self::assertArrayHasKey('src', $detail);

    foreach ([$this->collection, self::EXPLORE] as $feedId) {
      self::assertSame(200, $this->answerOf($feedId, $image, $this->ownerToken));
      self::assertEquals($detail, $this->responsePayload());
    }
  }

  #[Test]
  public function anItemOfASharedCollectionIsReadAsTheListShowsItAndNothingElseIs(): void {
    $this->fillCollection();
    $elsewhere = $this->uploadImage($this->ownerToken, true);
    $image = $this->images['a'];
    self::assertSame(404, $this->answerOf($this->collection, $image));

    $this->shareCollection();
    $rows = $this->listing(\sprintf('/api/feeds/%s/items', $this->collection))['data'];
    $resource = \array_column(\array_column($rows, 'resource'), null, 'id')[$image];

    self::assertSame(200, $this->answerOf($this->collection, $image));
    self::assertEquals($resource, $this->responsePayload());
    self::assertSame(404, $this->answerOf($this->collection, $elsewhere));
    self::assertSame(404, $this->answerOf($this->collection, $this->collection));
    self::assertSame(404, $this->answerOf(self::UNKNOWN_ID, $image));
  }

  /**
   * @param list<string> $shown
   */
  #[Test]
  #[TestWith(['owner', ['own', 'public', 'private']])]
  #[TestWith(['nonOwner', ['own', 'public', 'private']])]
  #[TestWith(['guest', ['own', 'public']])]
  public function anOldCollectionWithImagesOfOthersOpensTheItemsItLists(string $viewer, array $shown): void {
    $this->collection = $this->createCollection($this->ownerToken);
    $images = [
      'own' => $this->uploadImage($this->ownerToken, false),
      'public' => $this->uploadImage($this->nonOwnerToken, true),
      'private' => $this->uploadImage($this->nonOwnerToken, false),
    ];

    foreach ($images as $image) {
      $this->seedCollectionItem($this->collection, $image);
    }

    $this->shareCollection();
    $token = ['owner' => $this->ownerToken, 'nonOwner' => $this->nonOwnerToken, 'guest' => null][$viewer];
    $owners = ['own' => 'owner', 'public' => 'nonOwner', 'private' => 'nonOwner'];
    $rows = $this->listing(\sprintf('/api/feeds/%s/items', $this->collection), $token)['data'];
    $listed = \array_column(\array_column($rows, 'resource'), null, 'id');
    self::assertEqualsCanonicalizing($shown, \array_keys(\array_intersect($images, \array_keys($listed))));

    foreach ($images as $name => $image) {
      if (!isset($listed[$image])) {
        self::assertSame(404, $this->answerOf($this->collection, $image, $token));
        continue;
      }

      self::assertSame(200, $this->answerOf($this->collection, $image, $token), $name);

      if ($owners[$name] !== $viewer) {
        self::assertEquals($listed[$image], $this->responsePayload());
      }
    }
  }

  #[Test]
  public function anItemOfAClosedCollectionStaysClosedToTheOwnerOfTheImage(): void {
    $this->collection = $this->createCollection($this->ownerToken);
    $image = $this->uploadImage($this->nonOwnerToken, false);
    $this->seedCollectionItem($this->collection, $image);

    foreach ([$this->nonOwnerToken, null] as $token) {
      self::assertSame(404, $this->answerOf($this->collection, $image, $token));
    }
  }

  #[Test]
  public function anItemOfAGroupIsReadThroughTheGroupAndTheCollection(): void {
    $this->fillCollection();
    $group = $this->grouped('Trip', 'a');
    $this->shareCollection();

    self::assertSame(200, $this->answerOf($group, $this->images['a']));
    self::assertSame(200, $this->answerOf($this->collection, $this->images['a']));
    self::assertSame(404, $this->answerOf($group, $this->images['b']));
    self::assertSame(404, $this->answerOf($this->collection, $group));
  }

  #[Test]
  public function aLockedCollectionNamesItsShareForAnyItemAsItsListDoes(): void {
    $this->fillCollection();
    $this->added($this->ownerToken, self::EXPLORE, $this->images['b']);
    $elsewhere = $this->uploadImage($this->ownerToken, false);
    $shareId = $this->shareCollection();
    $this->setSharePassword($this->ownerToken, $shareId, 'share-password');

    foreach (['a', 'b'] as $name) {
      self::assertSame(423, $this->answerOf($this->collection, $this->images[$name]));
      self::assertSame($shareId, $this->responsePayload()['shareId'] ?? null);
    }

    self::assertSame(423, $this->answerOf($this->collection, $elsewhere));
    self::assertSame(423, $this->sendJson('GET', \sprintf('/api/feeds/%s/items', $this->collection)));
    self::assertSame($shareId, $this->responsePayload()['shareId'] ?? null);
  }

  #[Test]
  public function whatADeletedUserLeftBehindIsReadNoLonger(): void {
    $admin = $this->bootAdministrator();
    $image = $this->uploadImage($this->ownerToken, true);
    $collection = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, self::EXPLORE, $collection);
    $this->database();
    $this->softDelete($admin, $this->ownerId);
    self::assertSame([], $this->listing('/api/feeds/explore/items')['data']);

    self::assertSame(404, $this->answerOf(self::EXPLORE, $image));
    self::assertSame(404, $this->answerOf(self::EXPLORE, $collection));
  }

  #[Test]
  public function anItemIsMovedByItsOwnIdAndReadByTheIdOfItsResource(): void {
    $this->fillCollection();
    $image = $this->images['a'];

    self::assertSame(404, $this->answerOf($this->collection, $this->item('a'), $this->ownerToken));
    self::assertSame(200, $this->answerOf($this->collection, $image, $this->ownerToken));
    self::assertSame(404, $this->moveItem($this->ownerToken, $this->collection, $image, ['before' => $this->item('b')]));
    $this->assertSucceeded($this->moveItem($this->ownerToken, $this->collection, $this->item('a'), ['before' => $this->item('b')]));
  }
}
