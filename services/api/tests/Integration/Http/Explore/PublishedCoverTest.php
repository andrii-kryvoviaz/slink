<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Explore;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Voter\AccessTestCase;

#[Group('sc-1723')]
final class PublishedCoverTest extends AccessTestCase {
  use DrivesContracts;
  use DrivesExplore;
  use DrivesFeeds;

  #[Test]
  #[TestWith([false])]
  #[TestWith([true])]
  public function theCoverShowsNoImageThatItsAdderDoesNotOwn(bool $holdsOwnImage): void {
    $this->bootActors();
    $collectionId = $this->collectionWith();
    $this->seedCollectionItem($collectionId, $this->uploadImage($this->bootAdministrator(), false));
    $expected = 404;

    if ($holdsOwnImage) {
      $this->database();
      $this->seedCollectionItem($collectionId, $this->uploadImage($this->ownerToken, false));
      $expected = 200;
    }

    $this->database();
    $this->added($this->ownerToken, 'explore', $collectionId);
    $this->database();

    self::assertSame(
      $expected,
      $this->sendJson('GET', \sprintf('/api/collections/%s/cover', $collectionId), $this->nonOwnerToken),
    );
    $this->database();
    $listed = $this->rows('/api/collections', $this->ownerToken)[0]['collection']['coverUrl'] ?? null;
    self::assertSame($holdsOwnImage, $listed !== null);
  }

  #[Test]
  public function aCoverStoredBeforeTheUpgradeIsNotServed(): void {
    $this->bootActors();
    $own = $this->uploadImage($this->ownerToken, false);
    $collectionId = $this->collectionWith($own);
    $this->seedCollectionItem($collectionId, $this->uploadImage($this->bootAdministrator(), false));
    $this->storage()->cache()->write(Key::of($collectionId, 'avif'), 'a collage with the image of another user');
    $this->added($this->ownerToken, 'explore', $collectionId);

    self::assertSame($this->coverInOrder($this->ownerToken, $own), $this->coverOf(null, $collectionId));
  }

  #[Test]
  public function aCoverMissingAnUnreadableImageIsKeptOnlyBriefly(): void {
    static::mockTime('2026-12-26 10:15:00');
    $this->bootActors();
    $readable = $this->uploadImage($this->ownerToken, false);
    $unreadable = $this->uploadImage($this->ownerToken, false);
    $collectionId = $this->collectionWith($readable, $unreadable);
    $this->added($this->ownerToken, 'explore', $collectionId);
    $images = $this->storage()->images();
    $file = Key::parse($unreadable . '.png');
    $content = (string) $images->read($file);

    $images->delete($file);
    $incomplete = $this->coverOf(null, $collectionId);
    $images->write($file, $content);
    self::assertSame($incomplete, $this->coverOf(null, $collectionId));

    static::mockTime('2026-12-26 11:15:00');
    $cover = $this->coverOf(null, $collectionId);
    self::assertNotSame($incomplete, $cover);
    self::assertSame($this->coverInOrder($this->ownerToken, $readable, $unreadable), $cover);
  }

  #[Test]
  public function aDeletedImageLeavesTheCover(): void {
    $this->bootActors();
    $kept = $this->uploadImage($this->ownerToken, false);
    $deleted = $this->uploadImage($this->ownerToken, false);
    $collectionId = $this->collectionWith($kept, $deleted);
    $this->added($this->ownerToken, 'explore', $collectionId);
    $served = $this->coverOf(null, $collectionId);

    $this->database();
    $this->assertSucceeded($this->apiRequest('DELETE', \sprintf('/api/media/%s', $deleted), $this->ownerToken));

    $cover = $this->coverOf(null, $collectionId);
    self::assertNotSame($served, $cover);
    self::assertSame($this->coverInOrder($this->ownerToken, $kept), $cover);
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function aBrowserAsksAgainForAStoredCover(string $actor): void {
    $this->bootActors();
    $token = null;

    if ($actor === 'nonOwner') {
      $token = $this->nonOwnerToken;
    }

    $removed = $this->uploadImage($this->ownerToken, false);
    $collectionId = $this->collectionWith($this->uploadImage($this->ownerToken, false), $removed);
    $this->added($this->ownerToken, 'explore', $collectionId);
    $this->coverOf($token, $collectionId);
    $headers = $this->client->getResponse()->headers;
    $etag = (string) $headers->get('ETag');

    self::assertTrue($headers->hasCacheControlDirective('no-cache'));
    self::assertTrue($headers->hasCacheControlDirective('private'));
    self::assertSame(304, $this->revalidated($token, $collectionId, $etag));

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, $collectionId, [$removed]));
    self::assertSame(200, $this->revalidated($token, $collectionId, $etag));
    $changed = (string) $this->client->getResponse()->headers->get('ETag');

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, 'explore', [$collectionId]));
    self::assertSame(404, $this->revalidated($token, $collectionId, $changed));
  }

  private function revalidated(?string $token, string $collectionId, string $etag): int {
    $this->database();

    return $this->apiRequest(
      'GET',
      \sprintf('/api/collections/%s/cover', $collectionId),
      $token,
      ['HTTP_IF_NONE_MATCH' => $etag],
    );
  }

  private function storage(): StorageInterface {
    /** @var StorageInterface $storage */
    $storage = static::getContainer()->get(StorageInterface::class);

    return $storage;
  }
}
