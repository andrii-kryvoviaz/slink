<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Feed\DrivesListing;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
final class MediaListingTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesListing;

  private string $ownerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForCollectionShares' => false]);
    $this->ownerId = $this->createUser('media-list-owner@local.test', 'medialistowner', self::PASSWORD);
    $this->createUser('media-list-non-owner@local.test', 'medialistnonowner', self::PASSWORD);
    $this->ownerToken = $this->login('medialistowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('medialistnonowner', self::PASSWORD);
  }

  private function image(bool $isPublic = false): string {
    $this->database();

    return $this->uploadImage($this->ownerToken, $isPublic);
  }

  /**
   * @return array<string, mixed>
   */
  private function single(string $id, ?string $token): array {
    $this->database();
    $payload = $this->read('/api/media/' . $id, $token);
    $resource = $payload['data'] ?? $payload;
    self::assertIsArray($resource);

    /** @var array<string, mixed> $resource */
    return $resource;
  }

  #[Test]
  public function mediaListsTheCallersPrivateAndPublicImagesNewestFirst(): void {
    $clock = self::mockTime();
    $private = $this->image();
    $clock->sleep(2);
    $public = $this->image(true);
    $clock->sleep(2);
    $theirs = $this->uploadImage($this->nonOwnerToken, true);

    $rows = $this->listing('/api/media', $this->ownerToken)['data'];

    self::assertSame([$public, $private], \array_column($rows, 'id'));
    $this->assertImageResource($rows[0], $public, $this->ownerId, true);
    $this->assertImageResource($rows[1], $private, $this->ownerId, false, \sprintf('/api/media/%s.png', $private));
    self::assertSame([$theirs], \array_column($this->listing('/api/media', $this->nonOwnerToken)['data'], 'id'));
  }

  #[Test]
  public function aGuestIsRefusedTheMediaList(): void {
    $this->image(true);
    $this->database();

    self::assertSame(401, $this->sendJson('GET', '/api/media'));
  }

  #[Test]
  public function mediaSortsSearchesAndFiltersByTagLikeHistory(): void {
    $clock = self::mockTime();
    $popular = $this->image();
    $clock->sleep(2);
    $plain = $this->image(true);
    $this->describe($this->ownerToken, $popular, 'the harbour at noon');
    $this->setViews($popular, 9);
    $this->setViews($plain, 1);
    $tagId = $this->createTag($this->ownerToken, 'boats');
    $this->tag($this->ownerToken, $popular, $tagId);

    foreach ([
      'orderBy=views&order=desc' => [$popular, $plain],
      'orderBy=createdAt&order=asc' => [$popular, $plain],
      'searchBy=description&searchTerm=harbour' => [$popular],
      'tagIds[]=' . $tagId => [$popular],
    ] as $query => $expected) {
      self::assertSame(
        $expected,
        \array_column($this->listing('/api/media?' . $query, $this->ownerToken)['data'], 'id'),
        $query,
      );
    }

    $rows = $this->listing('/api/media?includeTags=1&tagIds[]=' . $tagId, $this->ownerToken)['data'];
    self::assertIsArray($rows[0]['tags']);
    self::assertSame([$tagId], \array_column($rows[0]['tags'], 'id'));
    self::assertSame(9, $rows[0]['views']);
  }

  #[Test]
  public function followingNextReturnsEachOwnImageOnceAndKeepsTheFilters(): void {
    $clock = self::mockTime();
    $expected = [];

    for ($index = 0; $index < 5; $index++) {
      $imageId = $this->image($index % 2 === 0);
      $this->describe($this->ownerToken, $imageId, 'harbour ' . $index);
      \array_unshift($expected, $imageId);
      $clock->sleep(2);
      $this->image();
      $clock->sleep(2);
    }

    $pages = $this->pages('/api/media?limit=2&searchBy=description&searchTerm=harbour&includeTags=1', $this->ownerToken);

    self::assertSame([2, 2, 1], $this->sizes($pages));
    self::assertSame($expected, \array_column($this->flatten($pages), 'id'));
  }

  #[Test]
  #[TestWith(['owner', false, 200])]
  #[TestWith(['owner', true, 200])]
  #[TestWith(['nonOwner', true, 200])]
  #[TestWith(['nonOwner', false, 404])]
  #[TestWith(['guest', true, 200])]
  #[TestWith(['guest', false, 404])]
  public function aSingleImageIsReadByWhoeverMayViewIt(string $viewer, bool $isPublic, int $status): void {
    $imageId = $this->image($isPublic);
    $token = ['owner' => $this->ownerToken, 'nonOwner' => $this->nonOwnerToken, 'guest' => null][$viewer];
    $this->database();

    self::assertSame($status, $this->sendJson('GET', '/api/media/' . $imageId, $token));

    if ($status === 200) {
      $url = null;

      if (!$isPublic) {
        $url = \sprintf('/api/media/%s.png', $imageId);
      }

      $this->assertImageResource($this->single($imageId, $token), $imageId, $this->ownerId, $isPublic, $url);
    }
  }

  #[Test]
  public function anImageOfAPublishedCollectionIsReadByAVisitor(): void {
    $imageId = $this->image();
    $collectionId = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, $collectionId, $imageId);
    $this->database();
    $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $collectionId));

    $this->assertImageResource(
      $this->read(\sprintf('/api/feeds/%s/items/%s', $collectionId, $imageId), $this->nonOwnerToken),
      $imageId,
      $this->ownerId,
      false,
      \sprintf('/api/media/collection/%s/items/%s.png', $collectionId, $imageId),
    );
  }

  #[Test]
  public function aSingleReadCarriesTheViewsOfTheResourceAndRefusesACollection(): void {
    $imageId = $this->image();
    $this->setViews($imageId, 5);

    self::assertSame(5, $this->single($imageId, $this->ownerToken)['views']);

    $collectionId = $this->createCollection($this->ownerToken);
    $this->database();
    self::assertSame(404, $this->sendJson('GET', '/api/media/' . $collectionId, $this->ownerToken));
  }
}
