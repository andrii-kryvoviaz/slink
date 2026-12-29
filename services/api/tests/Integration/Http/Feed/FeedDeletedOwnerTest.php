<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
final class FeedDeletedOwnerTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesListing;

  private const string FEED = '/api/feeds/explore/items';

  #[Test]
  public function aDeletedOwnersImagesLeaveTheExploreFeedAndItsCount(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $adminId = $this->createUser('feed-deleted-admin@local.test', 'feeddeletedadmin', self::PASSWORD);
    $this->grantAdmin($adminId);
    $adminToken = $this->login('feeddeletedadmin', self::PASSWORD);
    $this->createUser('feed-deleted-keeper@local.test', 'feeddeletedkeeper', self::PASSWORD);
    $keeperToken = $this->login('feeddeletedkeeper', self::PASSWORD);
    $this->database();
    $keeperImage = $this->uploadImage($keeperToken, true);

    $ownerId = $this->createUser('feed-deleted-owner@local.test', 'feeddeletedowner', self::PASSWORD);
    $ownerToken = $this->login('feeddeletedowner', self::PASSWORD);
    $this->database();
    $this->uploadImage($ownerToken, true);
    $this->uploadImage($ownerToken, true);
    $this->database();

    $this->softDelete($adminToken, $ownerId);
    $page = $this->listing(self::FEED . '?limit=2');

    self::assertSame([$keeperImage], $this->resourceIds($page['data']));
    self::assertSame(1, $page['meta']['total']);
    self::assertArrayNotHasKey('next', $page['meta']);
  }

  #[Test]
  public function aSharedCollectionNeitherListsNorCountsTheImagesOfADeletedOwner(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->grantAdmin($this->createUser('feed-shared-admin@local.test', 'feedsharedadmin', self::PASSWORD));
    $adminToken = $this->login('feedsharedadmin', self::PASSWORD);
    $ownerId = $this->createUser('feed-shared-owner@local.test', 'feedsharedowner', self::PASSWORD);
    $ownerToken = $this->login('feedsharedowner', self::PASSWORD);
    $collection = $this->createCollection($ownerToken);
    $this->database();
    $image = $this->uploadImage($ownerToken, false);
    $this->database();
    $grouped = $this->uploadImage($ownerToken, false);
    $this->added($ownerToken, $collection, $image, $grouped);
    $this->assertSucceeded($this->sendJson('POST', \sprintf('/api/feeds/%s/groups', $collection), $ownerToken, [
      'name' => 'Trip',
      'itemIds' => [$this->itemOf($collection, $grouped)],
    ]));
    $this->publishShare($ownerToken, $this->createCollectionShare($ownerToken, $collection));
    $download = \sprintf('/api/collections/%s/download', $collection);
    $cover = \sprintf('/api/collections/%s/cover', $collection);
    $preview = \sprintf('/api/media/collection/%s/items/%s.png', $collection, $image);
    self::assertSame(200, $this->apiRequest('GET', $download));
    self::assertSame(200, $this->apiRequest('GET', $cover));
    self::assertSame(200, $this->apiRequest('GET', $preview));

    $this->softDelete($adminToken, $ownerId);
    self::assertSame(404, $this->apiRequest('GET', $download));
    self::assertSame(404, $this->apiRequest('GET', $cover));
    self::assertSame(404, $this->apiRequest('GET', $preview));
    $page = $this->listing(\sprintf('/api/feeds/%s/items', $collection));

    self::assertSame([], \array_values(\array_filter($this->resourceIds($page['data']))));
    $groups = \array_values(\array_filter(\array_column($page['data'], 'group')));
    self::assertCount(1, $groups);
    self::assertSame(\count($page['data']), $page['meta']['total']);
    self::assertSame(0, $groups[0]['itemCount']);

    $members = $this->listing(\sprintf('/api/feeds/%s/items', $groups[0]['id']));
    self::assertSame([[], 0], [$members['data'], $members['meta']['total']]);

    /** @var ContentRepositoryInterface $contents */
    $contents = static::getContainer()->get(ContentRepositoryInterface::class);
    /** @var ItemRepositoryInterface $items */
    $items = static::getContainer()->get(ItemRepositoryInterface::class);

    foreach ([null, Audience::guest(opensPublic: false), Audience::member(ID::fromString($ownerId))] as $audience) {
      self::assertSame([], $contents->countByCollectionIds([$collection], $audience));
      self::assertSame([], $items->countByFeedIds([$groups[0]['id']], $audience));
    }

    self::assertSame(0, $contents->countByCollectionIds([$collection])[$collection] ?? 0);
  }
}
