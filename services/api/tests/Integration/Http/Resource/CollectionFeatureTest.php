<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1219')]
final class CollectionFeatureTest extends HttpTestCase {
  use DispatchesFeatures;
  use DrivesContracts;

  private const array tables = ['bookmark', 'comment', 'notification'];

  private string $ownerId = '';
  private string $nonOwnerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $imageId = '';
  private string $collectionId = '';

  private function seed(): void {
    $this->setAccessSettings([]);
    $this->ownerId = $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->nonOwnerId = $this->createUser('nonowner@local.test', 'nonowneruser', self::PASSWORD);
    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
    $this->nonOwnerToken = $this->login('nonowneruser', self::PASSWORD);
    $this->imageId = $this->uploadImage($this->ownerToken, true);
    $this->collectionId = $this->createCollection($this->ownerToken);
    $this->addImageToCollection($this->ownerToken, $this->collectionId, $this->imageId);
    $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $this->collectionId));
  }

  private function assertNothingWrittenFor(string $resourceId): void {
    foreach (self::tables as $table) {
      self::assertSame(0, $this->countRowsByColumn($table, 'resource_id', $resourceId), $table);
    }
  }

  /**
   * @return iterable<string, array{string, string, string, int}>
   */
  public static function featurePaths(): iterable {
    yield 'add bookmark' => ['POST', 'bookmark', 'nonOwner', 201];
    yield 'remove bookmark' => ['DELETE', 'bookmark', 'nonOwner', 200];
    yield 'bookmark status' => ['GET', 'bookmark/status', 'nonOwner', 200];
    yield 'bookmarkers' => ['GET', 'bookmarkers', 'owner', 200];
    yield 'read comments' => ['GET', 'comments', 'nonOwner', 200];
    yield 'create comment' => ['POST', 'comments', 'nonOwner', 201];
  }

  #[Test]
  #[DataProvider('featurePaths')]
  public function aCollectionPathIsNotFoundAndWritesNothing(string $method, string $suffix, string $actor, int $onMedia): void {
    $this->seed();
    $body = $method === 'POST' ? ['content' => 'words'] : null;

    self::assertSame($onMedia, $this->sendJson(
      $method,
      \sprintf('/api/media/%s/%s', $this->imageId, $suffix),
      $actor === 'owner' ? $this->ownerToken : $this->nonOwnerToken,
      $body,
    ));

    foreach ([$this->ownerToken, $this->nonOwnerToken] as $token) {
      self::assertSame(404, $this->sendJson($method, \sprintf('/api/collections/%s/%s', $this->collectionId, $suffix), $token, $body));
    }

    $this->assertNothingWrittenFor($this->collectionId);
  }

  #[Test]
  public function anIdUnderTheOtherPathTypeIsNotFound(): void {
    $this->seed();

    self::assertSame(200, $this->sendJson('GET', \sprintf('/api/media/%s/comments', $this->imageId), $this->ownerToken));
    self::assertSame(404, $this->sendJson('GET', \sprintf('/api/media/%s/comments', $this->collectionId), $this->ownerToken));
    self::assertSame(404, $this->sendJson('GET', \sprintf('/api/collections/%s/comments', $this->imageId), $this->ownerToken));
    self::assertSame(404, $this->sendJson('POST', \sprintf('/api/collections/%s/bookmark', $this->imageId), $this->nonOwnerToken));
    $this->assertNothingWrittenFor($this->imageId);
    $this->assertNothingWrittenFor($this->collectionId);
  }

  #[Test]
  public function aMissingResourceIsNotFound(): void {
    $this->seed();
    $body = ['content' => 'words'];

    self::assertSame(201, $this->sendJson('POST', \sprintf('/api/media/%s/comments', $this->imageId), $this->nonOwnerToken, $body));
    self::assertSame(404, $this->sendJson('GET', \sprintf('/api/media/%s/comments', self::UNKNOWN_ID), $this->ownerToken));
    self::assertSame(404, $this->sendJson('POST', \sprintf('/api/media/%s/comments', self::UNKNOWN_ID), $this->nonOwnerToken, $body));
    self::assertSame(404, $this->sendJson('POST', \sprintf('/api/media/%s/bookmark', self::UNKNOWN_ID), $this->nonOwnerToken));
    $this->assertNothingWrittenFor(self::UNKNOWN_ID);
  }

  #[Test]
  public function theAddBookmarkCommandRefusesACollection(): void {
    $this->seed();

    $this->assertRefused(fn () => $this->dispatchBookmark($this->collectionId, $this->nonOwnerId));
    $this->assertNothingWrittenFor($this->collectionId);

    $this->dispatchBookmark($this->imageId, $this->nonOwnerId);
    self::assertSame(1, $this->countRowsByColumn('bookmark', 'resource_id', $this->imageId));
  }

  #[Test]
  public function theCreateCommentCommandRefusesACollection(): void {
    $this->seed();

    $this->assertRefused(fn () => $this->dispatchComment($this->collectionId, $this->ownerId));
    $this->assertNothingWrittenFor($this->collectionId);

    $this->dispatchComment($this->imageId, $this->ownerId);
    self::assertSame(1, $this->countRowsByColumn('comment', 'resource_id', $this->imageId));
  }
}
