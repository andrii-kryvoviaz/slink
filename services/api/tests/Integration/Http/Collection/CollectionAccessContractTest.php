<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Collection;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1211')]
final class CollectionAccessContractTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $collection = '';
  private string $image = '';
  private string $second = '';

  private function bootActors(): void {
    $this->createUser('contract-owner@local.test', 'contractowner', self::PASSWORD);
    $this->createUser('contract-non-owner@local.test', 'contractnonowner', self::PASSWORD);

    $this->ownerToken = $this->login('contractowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('contractnonowner', self::PASSWORD);
  }

  private function token(string $actor): ?string {
    return match ($actor) {
      'owner' => $this->ownerToken,
      'nonOwner' => $this->nonOwnerToken,
      'guest' => null,
      default => throw new \LogicException(\sprintf('Unknown actor "%s".', $actor)),
    };
  }

  private function bootCollection(): void {
    $this->bootActors();
    $this->collection = $this->createCollection($this->ownerToken);
    $this->image = $this->uploadImage($this->ownerToken, false);
    $this->addImageToCollection($this->ownerToken, $this->collection, $this->image);
  }

  private function path(string $suffix): string {
    return \sprintf('/api/collections/%s/%s', $this->collection, $suffix);
  }

  private function feedPath(): string {
    return \sprintf('/api/feeds/%s/items', $this->collection);
  }

  private function collectionPath(): string {
    return \sprintf('/api/collections/%s', $this->collection);
  }

  private function publishCollection(): void {
    $share = $this->createCollectionShare($this->ownerToken, $this->collection);
    $this->publishShare($this->ownerToken, $share);
  }

  /**
   * @return array<string, mixed>
   */
  private function ownerCollection(): array {
    $rows = $this->rows('/api/collections', $this->ownerToken);
    self::assertCount(1, $rows);

    return $rows[0];
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function unsharedItemsAreHiddenFromOthers(string $actor): void {
    $this->bootCollection();

    foreach ([$this->feedPath(), $this->path('download')] as $path) {
      self::assertSame(404, $this->sendJson('GET', $path, $this->token($actor)), $path);
    }
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function sharedItemsAreReadableByOthers(string $actor): void {
    $this->bootCollection();
    $this->publishCollection();

    self::assertSame([$this->image], \array_column(\array_column($this->rows($this->feedPath(), $this->token($actor)), 'resource'), 'id'));
  }

  #[Test]
  #[Group('sc-1723')]
  public function itemsExistRequiresSignInWhenCollectionSharesDo(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForCollectionShares' => true]);
    $this->bootCollection();
    $this->publishCollection();

    self::assertSame(404, $this->sendJson('GET', $this->feedPath()));
  }

  #[Test]
  #[Group('sc-1723')]
  public function coverOfAPrivateCollectionIsServedToTheOwnerOnly(): void {
    $this->bootCollection();

    self::assertSame(200, $this->sendJson('GET', $this->path('cover'), $this->ownerToken));
    self::assertSame('image/avif', $this->client->getResponse()->headers->get('content-type'));
    self::assertSame(404, $this->sendJson('GET', $this->path('cover'), $this->nonOwnerToken));
    self::assertSame(404, $this->sendJson('GET', $this->path('cover')));
  }

  #[Test]
  public function coverOfAnEmptyCollectionIsNotFound(): void {
    $this->bootActors();
    $this->collection = $this->createCollection($this->ownerToken);

    self::assertSame(404, $this->sendJson('GET', $this->path('cover'), $this->ownerToken));
  }

  #[Test]
  public function guestCannotCreateOrListCollections(): void {
    self::assertSame(401, $this->sendJson('POST', '/api/collections', null, ['name' => 'stray']));
    self::assertSame(401, $this->sendJson('GET', '/api/collections'));
  }

  #[Test]
  public function onlyTheOwnerRenamesACollection(): void {
    $this->bootCollection();
    $body = ['name' => 'renamed'];

    self::assertSame(401, $this->sendJson('PATCH', $this->collectionPath(), null, $body));
    self::assertSame(403, $this->sendJson('PATCH', $this->collectionPath(), $this->nonOwnerToken, $body));
    self::assertSame('functional-collection', $this->ownerCollection()['collection']['name'] ?? null);
    self::assertSame(200, $this->sendJson('PATCH', $this->collectionPath(), $this->ownerToken, $body));
    self::assertSame('renamed', $this->ownerCollection()['collection']['name'] ?? null);
  }

  #[Test]
  public function onlyTheOwnerDeletesACollection(): void {
    $this->bootCollection();

    self::assertSame(401, $this->sendJson('DELETE', $this->collectionPath()));
    self::assertSame(403, $this->sendJson('DELETE', $this->collectionPath(), $this->nonOwnerToken));
    self::assertSame($this->collection, $this->ownerCollection()['id']);
  }

  #[Test]
  public function onlyTheOwnerRemovesOrReordersItems(): void {
    $this->bootCollection();
    $this->second = $this->uploadImage($this->ownerToken, false);
    $this->addImageToCollection($this->ownerToken, $this->collection, $this->second);
    $move = \sprintf('/api/feeds/%s/items/%s', $this->collection, $this->itemOf($this->collection, $this->second));
    $place = ['after' => $this->itemOf($this->collection, $this->image)];
    $remove = ['resourceIds' => [$this->image]];

    self::assertSame(401, $this->sendJson('PATCH', $move, null, $place));
    self::assertSame(403, $this->sendJson('PATCH', $move, $this->nonOwnerToken, $place));
    self::assertSame(204, $this->sendJson('PATCH', $move, $this->ownerToken, $place));
    self::assertSame(401, $this->sendJson('DELETE', $this->feedPath(), null, $remove));
    self::assertSame(403, $this->sendJson('DELETE', $this->feedPath(), $this->nonOwnerToken, $remove));
    self::assertSame(200, $this->sendJson('DELETE', $this->feedPath(), $this->ownerToken, $remove));
    self::assertSame([$this->second], \array_column(\array_column($this->rows($this->feedPath(), $this->ownerToken), 'resource'), 'id'));
  }

  #[Test]
  public function onlyTheOwnerSharesACollection(): void {
    $this->bootCollection();

    self::assertSame(401, $this->sendJson('POST', $this->path('shares')));
    self::assertSame(404, $this->sendJson('POST', $this->path('shares'), $this->nonOwnerToken));
    self::assertSame(201, $this->sendJson('POST', $this->path('shares'), $this->ownerToken));
  }
}
