<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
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
}
