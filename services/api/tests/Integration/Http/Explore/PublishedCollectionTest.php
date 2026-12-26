<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Explore;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Voter\AccessTestCase;

#[Group('sc-1723')]
#[Group('sc-1227')]
final class PublishedCollectionTest extends AccessTestCase {
  use DrivesContracts;
  use DrivesExplore;
  use DrivesFeeds;

  private const string EXPLORE = 'explore';

  private string $collection = '';
  private string $image = '';

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
    $this->image = $this->uploadImage($this->ownerToken, false);
    $this->collection = $this->collectionWith($this->image);
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function aPublishedCollectionOpensWhole(string $actor): void {
    self::assertSame($this->every(404), $this->answers($actor));

    $this->publish();

    self::assertSame($this->every(200), $this->answers($actor));
    self::assertSame($this->collection, $this->page($actor)['id']);
    self::assertSame([$this->image], $this->feedIds($actor));
    self::assertSame(
      $this->coverOf($this->ownerToken, $this->collection),
      $this->coverOf($this->tokenOf($actor), $this->collection),
    );
    self::assertSame(
      $this->fileNames($this->image),
      $this->zippedFiles($this->tokenOf($actor), $this->collection),
    );
  }

  #[Test]
  public function onlyAGuestIsRefusedAPublishedCollectionWhileUnauthenticatedAccessIsOff(): void {
    $this->publish();
    $this->setAccessSettings(['allowUnauthenticatedAccess' => false]);

    self::assertSame($this->every(404), $this->answers('guest'));
    self::assertSame($this->every(200), $this->answers('nonOwner'));
  }

  #[Test]
  #[TestWith(['searchTerm=NORTHERN', true])]
  #[TestWith(['searchTerm=seagulls', true])]
  #[TestWith(['searchBy=description&searchTerm=northern', true])]
  #[TestWith(['searchBy=description&searchTerm=seagulls', true])]
  #[TestWith(['searchBy=hashtag&searchTerm=coast', true])]
  #[TestWith(['searchBy=user&searchTerm=northern', false])]
  #[TestWith(['searchTerm=mountains', false])]
  public function aPublishedCollectionIsFoundInExploreByItsNameAndDescription(string $query, bool $found): void {
    $this->assertSucceeded($this->sendJson('PATCH', '/api/collections/' . $this->collection, $this->ownerToken, [
      'name' => 'Northern harbour',
      'description' => 'Boats and seagulls #coast',
    ]));
    $this->publish();

    self::assertSame($found, \in_array($this->collection, $this->resourceIds('/api/feeds/explore/items?' . $query, 'guest'), true));
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function unpublishingClosesTheCollectionAtOnce(string $actor): void {
    $this->publish();
    self::assertSame($this->every(200), $this->answers($actor));

    $this->unpublish();

    self::assertSame($this->every(404), $this->answers($actor));
    self::assertSame($this->every(200), $this->answers('owner'));
  }

  #[Test]
  public function unpublishingKeepsACollectionOpenThroughItsShare(): void {
    $this->publishedCollectionShare($this->collection);
    $this->publish();
    $this->unpublish();

    self::assertSame($this->every(200), $this->answers('nonOwner'));
    self::assertSame($this->every(200), $this->answers('guest'));
  }

  #[Test]
  public function theGuestGateOfSharesDoesNotCloseAPublishedCollection(): void {
    $this->publishedCollectionShare($this->collection);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForCollectionShares' => true]);

    self::assertSame($this->every(404), $this->answers('guest'));
    self::assertSame($this->every(200), $this->answers('nonOwner'));

    $this->publish();

    self::assertSame($this->every(200), $this->answers('guest'));

    $this->unpublish();

    self::assertSame($this->every(404), $this->answers('guest'));
  }

  #[Test]
  #[TestWith(['nonOwner', 'locked'])]
  #[TestWith(['guest', 'locked'])]
  #[TestWith(['nonOwner', 'expired'])]
  #[TestWith(['guest', 'expired'])]
  public function aClosedShareDoesNotCloseAPublishedCollection(string $actor, string $state): void {
    $clock = self::mockTime();

    if ($state === 'locked') {
      $this->lockedCollectionShare($this->collection);
    } else {
      $this->setShareExpiration($this->ownerToken, $this->publishedCollectionShare($this->collection), $this->futureIso(1));
    }

    $this->publish();
    $clock->sleep(2);

    self::assertSame($this->every(200), $this->answers($actor));

    $this->unpublish();

    self::assertNotContains(200, $this->answers($actor));
  }

  #[Test]
  public function aPrivateImageOpensThroughTheCollectionAndStaysUnpublished(): void {
    $media = \sprintf('/api/media/%s', $this->image);
    self::assertSame(404, $this->statusOf($media, 'nonOwner'));

    $this->publish();

    self::assertSame(404, $this->statusOf($media, 'nonOwner'));
    self::assertFalse($this->mediaOf($this->itemPath($this->image), 'nonOwner')['isPublic']);
    self::assertSame(200, $this->statusOf($this->imagePath($this->image), 'nonOwner'));
    self::assertSame([$this->collection], $this->resourceIds('/api/feeds/explore/items', 'nonOwner'));
    self::assertSame([], $this->resourceIds('/api/feeds/explore/items?type[]=image', 'nonOwner'));
    self::assertSame([$this->collection], $this->exploreList($this->nonOwnerToken));

    foreach (['media'] as $type) {
      $this->database();
      $status = $this->sendJson('POST', \sprintf('/api/%s/%s/bookmark', $type, $this->image), $this->nonOwnerToken);
      self::assertContains($status, [400, 403, 404], $type);
    }

    self::assertSame(0, $this->countRowsByColumn('bookmark', 'resource_id', $this->image));
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function anImageAddedByAnotherUserThanItsOwnerIsRefused(string $actor): void {
    $theirs = $this->uploadImage($this->bootAdministrator(), false);
    $this->seedCollectionItem($this->collection, $theirs);
    $this->publish();

    self::assertSame(200, $this->statusOf($this->imagePath($this->image), $actor));
    self::assertSame(404, $this->statusOf($this->imagePath($theirs), $actor));
    self::assertSame(404, $this->statusOf(\sprintf('/api/media/%s', $theirs), $actor));
    self::assertSame(200, $this->statusOf($this->itemPath($this->image), $actor));
    self::assertSame(404, $this->statusOf($this->itemPath($theirs), $actor));
    self::assertSame(
      $this->fileNames($this->image),
      $this->zippedFiles($this->tokenOf($actor), $this->collection),
    );
  }

  #[Test]
  public function theCollectionResponseCarriesItsPublicity(): void {
    self::assertFalse($this->page('owner')['isPublic'] ?? null);
    self::assertSame([false], $this->listedPublicity());

    $this->publish();

    self::assertTrue($this->page('owner')['isPublic'] ?? null);
    self::assertTrue($this->page('nonOwner')['isPublic'] ?? null);
    self::assertSame([true], $this->listedPublicity());

    $this->unpublish();

    self::assertFalse($this->page('owner')['isPublic'] ?? null);
    self::assertSame([false], $this->listedPublicity());
  }

  #[Test]
  public function thePublicityOfACollectionIsReadOnly(): void {
    $this->database();
    $this->assertSucceeded($this->sendJson('POST', '/api/collections', $this->ownerToken, ['name' => 'eager', 'isPublic' => true]));
    $this->database();
    $body = ['name' => 'renamed', 'isPublic' => true];
    $this->assertSucceeded($this->sendJson('PATCH', \sprintf('/api/collections/%s', $this->collection), $this->ownerToken, $body));

    self::assertSame([], $this->explored());
    self::assertSame('renamed', $this->page('owner')['collection']['name'] ?? null);
    self::assertSame([false, false], $this->listedPublicity());

    $this->publish();
    $this->database();
    $body = ['name' => 'renamed again', 'isPublic' => false];
    $this->assertSucceeded($this->sendJson('PATCH', \sprintf('/api/collections/%s', $this->collection), $this->ownerToken, $body));

    self::assertSame([$this->collection], $this->explored());
    self::assertTrue($this->page('owner')['isPublic'] ?? null);
  }

  #[Test]
  #[TestWith(['setting'])]
  #[TestWith(['preference'])]
  public function publicUploadsLeaveEveryCollectionPrivate(string $default): void {
    if ($default === 'setting') {
      $this->allowOnlyPublicImages();
    } else {
      $this->database();
      $this->assertSucceeded(
        $this->sendJson('PATCH', '/api/user/preferences', $this->ownerToken, ['media.defaultVisibility' => 'public']),
      );
    }

    $this->database();
    $uploaded = $this->uploadImage($this->ownerToken, false);
    $later = $this->collectionWith($uploaded);

    self::assertSame([$uploaded], $this->explored());
    self::assertSame([false, false], $this->listedPublicity());

    foreach ([$this->collection, $later] as $collectionId) {
      self::assertSame(404, $this->statusOf(\sprintf('/api/collections/%s', $collectionId), 'nonOwner'));
    }
  }

  private function publish(): void {
    $this->added($this->ownerToken, self::EXPLORE, $this->collection);
  }

  private function unpublish(): void {
    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, self::EXPLORE, [$this->collection]));
  }

  private function tokenOf(string $actor): ?string {
    return match ($actor) {
      'owner' => $this->ownerToken,
      'nonOwner' => $this->nonOwnerToken,
      'guest' => null,
      default => throw new \LogicException(\sprintf('Unknown actor "%s".', $actor)),
    };
  }

  private function path(string $suffix = ''): string {
    return \sprintf('/api/collections/%s%s', $this->collection, $suffix);
  }

  private function imagePath(string $imageId): string {
    return \sprintf('/api/media/collection/%s/items/%s.png', $this->collection, $imageId);
  }

  private function itemPath(string $imageId): string {
    return \sprintf('/api/feeds/%s/items/%s', $this->collection, $imageId);
  }

  /**
   * @return array<string, string>
   */
  private function paths(): array {
    return [
      'page' => $this->path(),
      'feed' => \sprintf('/api/feeds/%s/items', $this->collection),
      'item' => $this->itemPath($this->image),
      'image' => $this->imagePath($this->image),
      'cover' => $this->path('/cover'),
      'download' => $this->path('/download'),
    ];
  }

  /**
   * @return array<string, int>
   */
  private function every(int $status): array {
    return \array_map(static fn (string $path): int => $status, $this->paths());
  }

  /**
   * @return array<string, int>
   */
  private function answers(string $actor): array {
    return \array_map(fn (string $path): int => $this->statusOf($path, $actor), $this->paths());
  }

  private function statusOf(string $path, string $actor): int {
    $this->database();

    return $this->sendJson('GET', $path, $this->tokenOf($actor));
  }

  /**
   * @return array<string, mixed>
   */
  private function mediaOf(string $path, string $actor): array {
    $this->database();

    return $this->read($path, $this->tokenOf($actor));
  }

  /**
   * @return array<string, mixed>
   */
  private function page(string $actor): array {
    $this->database();
    $payload = $this->read($this->path(), $this->tokenOf($actor));
    /** @var array<string, mixed> $collection */
    $collection = $payload['data'] ?? $payload;

    return $collection;
  }

  /**
   * @return list<mixed>
   */
  private function feedIds(string $actor): array {
    return $this->resourceIds(\sprintf('/api/feeds/%s/items', $this->collection), $actor);
  }

  /**
   * @return list<mixed>
   */
  private function resourceIds(string $path, string $actor): array {
    $this->database();

    return \array_column(\array_column($this->rows($path, $this->tokenOf($actor)), 'resource'), 'id');
  }

  /**
   * @return list<mixed>
   */
  private function listedPublicity(): array {
    $this->database();

    return \array_map(
      static fn (array $collection): mixed => $collection['isPublic'] ?? null,
      $this->rows('/api/collections', $this->ownerToken),
    );
  }
}
