<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Bookmark;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1211')]
final class BookmarkAccessContractTest extends HttpTestCase {
  use DrivesContracts;

  private string $nonOwnerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $image = '';

  private function bootActors(): void {
    $this->createUser('contract-owner@local.test', 'contractowner', self::PASSWORD);
    $this->nonOwnerId = $this->createUser('contract-non-owner@local.test', 'contractnonowner', self::PASSWORD);

    $this->ownerToken = $this->login('contractowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('contractnonowner', self::PASSWORD);
  }

  private function bootImage(bool $isPublic = true): void {
    $this->bootActors();
    $this->image = $this->uploadImage($this->ownerToken, $isPublic);
  }

  private function path(string $suffix): string {
    return \sprintf('/api/image/%s/%s', $this->image, $suffix);
  }

  #[Test]
  public function statusReportsTheCallersBookmark(): void {
    $this->bootImage();
    self::assertSame(201, $this->sendJson('POST', $this->path('bookmark'), $this->nonOwnerToken));

    self::assertSame(
      ['isBookmarked' => true, 'bookmarkCount' => 1],
      $this->read($this->path('bookmark/status'), $this->nonOwnerToken),
    );
    self::assertSame(
      ['isBookmarked' => false, 'bookmarkCount' => 1],
      $this->read($this->path('bookmark/status'), $this->ownerToken),
    );
    self::assertSame(401, $this->sendJson('GET', $this->path('bookmark/status')));
  }

  #[Test]
  public function statusOfAPrivateImageIsHiddenFromNonOwner(): void {
    $this->bootImage(false);

    self::assertSame(404, $this->sendJson('GET', $this->path('bookmark/status'), $this->nonOwnerToken));
  }

  #[Test]
  #[TestWith(['POST'])]
  #[TestWith(['DELETE'])]
  public function guestCannotWriteBookmarks(string $method): void {
    $this->bootImage();

    self::assertSame(401, $this->sendJson($method, $this->path('bookmark')));
  }

  #[Test]
  public function existsAnswersForTheCallersBookmarksOnly(): void {
    $this->bootImage();
    self::assertSame(201, $this->sendJson('POST', $this->path('bookmark'), $this->nonOwnerToken));

    self::assertSame(['exists' => true], $this->read('/api/bookmarks/exists', $this->nonOwnerToken));
    self::assertSame(['exists' => false], $this->read('/api/bookmarks/exists', $this->ownerToken));
    self::assertSame(401, $this->sendJson('GET', '/api/bookmarks/exists'));
  }

  #[Test]
  public function onlyTheImageOwnerListsBookmarkers(): void {
    $this->bootImage();
    self::assertSame(201, $this->sendJson('POST', $this->path('bookmark'), $this->nonOwnerToken));

    self::assertSame([$this->nonOwnerId], \array_column($this->rows($this->path('bookmarkers'), $this->ownerToken), 'id'));
    self::assertSame(403, $this->sendJson('GET', $this->path('bookmarkers'), $this->nonOwnerToken));
    self::assertSame(401, $this->sendJson('GET', $this->path('bookmarkers')));
  }
}
