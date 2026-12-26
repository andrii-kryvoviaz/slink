<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Bookmark;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Feed\DrivesListing;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
final class BookmarkListingTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesListing;

  private const array SHARED_FIELDS = ['type', 'id', 'owner', 'isPublic', 'views', 'createdAt', 'bookmarkCount', 'isBookmarked', 'media'];

  private string $ownerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->ownerId = $this->createUser('bookmark-list-owner@local.test', 'bookmarklistowner', self::PASSWORD);
    $this->createUser('bookmark-list-non-owner@local.test', 'bookmarklistnonowner', self::PASSWORD);
    $this->ownerToken = $this->login('bookmarklistowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('bookmarklistnonowner', self::PASSWORD);
  }

  private function bookmarked(): string {
    $this->database();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $this->database();
    self::assertSame(201, $this->sendJson('POST', \sprintf('/api/media/%s/bookmark', $imageId), $this->nonOwnerToken));

    return $imageId;
  }

  #[Test]
  public function aBookmarkCarriesTheResourceInTheListingShape(): void {
    $imageId = $this->bookmarked();
    $this->setViews($imageId, 4);

    $rows = $this->listing('/api/bookmarks', $this->nonOwnerToken)['data'];

    self::assertCount(1, $rows);
    self::assertArrayHasKey('id', $rows[0]);
    self::assertArrayHasKey('createdAt', $rows[0]);
    self::assertArrayNotHasKey('image', $rows[0]);
    $resource = $rows[0]['resource'];
    self::assertIsArray($resource);
    $this->assertImageResource($resource, $imageId, $this->ownerId, true);
    self::assertSame(4, $resource['views']);
    self::assertSame(1, $resource['bookmarkCount']);
    self::assertTrue($resource['isBookmarked']);

    $listed = $this->listing('/api/feeds/explore/items', $this->nonOwnerToken)['data'][0]['resource'];
    self::assertIsArray($listed);
    $shared = \array_flip(self::SHARED_FIELDS);
    self::assertEquals(\array_intersect_key($listed, $shared), \array_intersect_key($resource, $shared));
  }

  #[Test]
  public function aResourceNoLongerPublicCarriesOnlyItsIdAndType(): void {
    $imageId = $this->bookmarked();
    $this->removeFromExplore($this->ownerToken, $imageId);

    $rows = $this->listing('/api/bookmarks', $this->nonOwnerToken)['data'];

    self::assertCount(1, $rows);
    self::assertArrayNotHasKey('image', $rows[0]);
    self::assertEquals(['id' => $imageId, 'type' => 'image'], $rows[0]['resource']);
  }

  #[Test]
  public function followingNextReturnsEachBookmarkOnce(): void {
    $clock = self::mockTime();
    $expected = [];

    for ($index = 0; $index < 5; $index++) {
      \array_unshift($expected, $this->bookmarked());
      $clock->sleep(2);
    }

    $pages = $this->pages('/api/bookmarks?limit=2', $this->nonOwnerToken);

    self::assertSame([2, 2, 1], $this->sizes($pages));
    self::assertSame($expected, $this->resourceIds($this->flatten($pages)));
  }
}
