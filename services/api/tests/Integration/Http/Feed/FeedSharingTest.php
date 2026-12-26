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
final class FeedSharingTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;

  /** @var array<string, string> */
  private array $ids = [];
  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $collection = '';

  private function bootSharedCollection(): void {
    $this->setAccessSettings(['requireAuthForCollectionShares' => false]);
    $this->ids['owner'] = $this->createUser('feed-share-owner@local.test', 'feedshareowner', self::PASSWORD);
    $this->ids['nonOwner'] = $this->createUser('feed-share-non-owner@local.test', 'feedsharenonowner', self::PASSWORD);
    $this->ownerToken = $this->login('feedshareowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('feedsharenonowner', self::PASSWORD);
    $this->collection = $this->createCollection($this->ownerToken);
    $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $this->collection));
  }

  private function url(string $imageId): string {
    return \sprintf('/api/image/collection/%s/items/%s.png', $this->collection, $imageId);
  }

  #[Test]
  #[TestWith(['owner', 'owner', 200])]
  #[TestWith(['nonOwner', 'nonOwner', 200])]
  #[TestWith(['nonOwner', 'owner', 404])]
  #[TestWith(['owner', 'nonOwner', 404])]
  #[TestWith(['nonOwner', null, 404])]
  #[TestWith(['owner', null, 404])]
  public function aViewerOpensAnItemOnlyWhenWhoeverAddedItOwnsIt(string $imageOwner, ?string $adder, int $status): void {
    $this->bootSharedCollection();
    $tokens = ['owner' => $this->ownerToken, 'nonOwner' => $this->nonOwnerToken];
    $image = $this->uploadImage($tokens[$imageOwner], false);
    $this->seedCollectionItem($this->collection, $image);
    $addedBy = null;

    if ($adder !== null) {
      $addedBy = $this->ids[$adder];
    }

    self::assertSame(1, $this->database()->executeStatement(
      'UPDATE item SET added_by = ? WHERE root_id = ? AND resource_id = ?',
      [$addedBy, $this->collection, $image],
    ));

    self::assertSame($status, $this->apiRequest('GET', $this->url($image)));
  }

  #[Test]
  #[TestWith(['nonOwner', 403])]
  #[TestWith(['guest', 401])]
  public function aShareViewerIsServedAnImageAndRefusedEveryWrite(string $actor, int $status): void {
    $this->bootSharedCollection();
    $first = $this->uploadImage($this->ownerToken, false);
    $second = $this->uploadImage($this->ownerToken, false);
    $this->added($this->ownerToken, $this->collection, $first, $second);
    $theirs = $this->uploadImage($this->nonOwnerToken, false);
    $token = ['nonOwner' => $this->nonOwnerToken, 'guest' => null][$actor];
    $firstItem = $this->itemOf($this->collection, $first);
    $secondItem = $this->itemOf($this->collection, $second);
    $before = $this->everyItem();

    self::assertSame(200, $this->apiRequest('GET', $this->url($first), $token));
    self::assertSame($status, $this->addToFeed($token, $this->collection, [$theirs]));
    self::assertSame($status, $this->removeFromFeed($token, $this->collection, [$first]));
    self::assertSame($status, $this->moveItem($token, $this->collection, $firstItem, ['before' => $secondItem]));
    self::assertSame($before, $this->everyItem());
  }
}
