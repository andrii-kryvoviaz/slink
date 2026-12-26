<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Bookmark;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1219')]
final class BookmarkResourceTest extends HttpTestCase {
  use DrivesContracts;

  private string $nonOwnerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  private function bootActors(): void {
    $this->setAccessSettings([]);
    $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->nonOwnerId = $this->createUser('nonowner@local.test', 'nonowneruser', self::PASSWORD);

    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
    $this->nonOwnerToken = $this->login('nonowneruser', self::PASSWORD);
  }

  private function path(string $id, string $suffix = 'bookmark'): string {
    return \sprintf('/api/media/%s/%s', $id, $suffix);
  }

  /**
   * @return array<string, mixed>
   */
  private function specificationError(string $exception, string $message): array {
    return [
      'error' => [
        'title' => 'Slink.Bookmark.Domain.Exception.' . $exception,
        'message' => 'Specification Error',
        'violations' => [['property' => 'imageId', 'message' => $message]],
      ],
    ];
  }

  #[Test]
  public function nonOwnerBookmarksAPublicImageAndRemovesTheBookmark(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);

    self::assertSame(201, $this->sendJson('POST', $this->path($imageId), $this->nonOwnerToken));
    self::assertSame(['isBookmarked' => true, 'bookmarkCount' => 1], $this->responsePayload());
    self::assertSame(1, $this->countRowsByColumn('bookmark', 'resource_id', $imageId));
    self::assertSame(
      ['isBookmarked' => true, 'bookmarkCount' => 1],
      $this->read($this->path($imageId, 'bookmark/status'), $this->nonOwnerToken),
    );
    self::assertSame(
      [$this->nonOwnerId],
      \array_column($this->rows($this->path($imageId, 'bookmarkers'), $this->ownerToken), 'id'),
    );
    self::assertSame(403, $this->sendJson('GET', $this->path($imageId, 'bookmarkers'), $this->nonOwnerToken));

    self::assertSame(200, $this->sendJson('DELETE', $this->path($imageId), $this->nonOwnerToken));
    self::assertSame(['isBookmarked' => false, 'bookmarkCount' => 0], $this->responsePayload());
    self::assertSame(0, $this->countRowsByColumn('bookmark', 'resource_id', $imageId));
  }

  #[Test]
  public function theOwnerIsRefusedABookmarkOfTheirOwnImage(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);

    self::assertSame(400, $this->sendJson('POST', $this->path($imageId), $this->ownerToken));
    self::assertSame(
      $this->specificationError('SelfBookmarkException', 'You cannot bookmark your own image'),
      $this->responsePayload(),
    );
    self::assertSame(0, $this->countRowsByColumn('bookmark', 'resource_id', $imageId));
  }

  #[Test]
  #[TestWith([false])]
  #[TestWith([true])]
  public function aPrivateImageIsNotBookmarkableEvenThroughASharedCollection(bool $shared): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);

    if ($shared) {
      $collectionId = $this->createCollection($this->ownerToken);
      $this->addImageToCollection($this->ownerToken, $collectionId, $imageId);
      $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $collectionId));
    }

    self::assertSame(400, $this->sendJson('POST', $this->path($imageId), $this->nonOwnerToken));
    self::assertSame(
      $this->specificationError('PrivateImageBookmarkException', 'Cannot bookmark a private image'),
      $this->responsePayload(),
    );
    self::assertSame(0, $this->countRowsByColumn('bookmark', 'resource_id', $imageId));
  }

  #[Test]
  public function aPrivateImageHidesItsBookmarkStatusFromANonOwner(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, false);

    self::assertSame(200, $this->sendJson('GET', $this->path($imageId, 'bookmark/status'), $this->ownerToken));
    self::assertSame(404, $this->sendJson('GET', $this->path($imageId, 'bookmark/status'), $this->nonOwnerToken));
  }

  #[Test]
  public function aGuestCannotWriteBookmarks(): void {
    $this->bootActors();
    $imageId = $this->uploadImage($this->ownerToken, true);

    self::assertSame(401, $this->sendJson('POST', $this->path($imageId)));
    self::assertSame(401, $this->sendJson('DELETE', $this->path($imageId)));
    self::assertSame(0, $this->countRowsByColumn('bookmark', 'resource_id', $imageId));
  }
}
