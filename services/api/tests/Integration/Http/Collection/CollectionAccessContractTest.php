<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Collection;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1211')]
final class CollectionAccessContractTest extends HttpTestCase {
  use DrivesContracts;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $collection = '';
  private string $image = '';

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
    return \sprintf('/api/collection/%s/%s', $this->collection, $suffix);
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
  public function existsAnswersForTheCallersCollectionsOnly(): void {
    $this->bootCollection();

    self::assertSame(['exists' => true], $this->read('/api/collections/exists', $this->ownerToken));
    self::assertSame(['exists' => false], $this->read('/api/collections/exists', $this->nonOwnerToken));
    self::assertSame(401, $this->sendJson('GET', '/api/collections/exists'));
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function unsharedItemsAreHiddenFromOthers(string $actor): void {
    $this->bootCollection();

    self::assertSame(['exists' => true], $this->read($this->path('items/exists'), $this->ownerToken));

    foreach (['items', 'items/exists', 'download'] as $suffix) {
      self::assertSame(404, $this->sendJson('GET', $this->path($suffix), $this->token($actor)), $suffix);
    }
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function sharedItemsAreReadableByOthers(string $actor): void {
    $this->bootCollection();
    $this->publishCollection();

    self::assertSame(['exists' => true], $this->read($this->path('items/exists'), $this->token($actor)));
    self::assertSame([$this->image], \array_column($this->rows($this->path('items'), $this->token($actor)), 'itemId'));
  }

  #[Test]
  #[Group('sc-1723')]
  public function itemsExistRequiresSignInWhenCollectionSharesDo(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForCollectionShares' => true]);
    $this->bootCollection();
    $this->publishCollection();

    self::assertSame(401, $this->sendJson('GET', $this->path('items/exists')));
    self::assertSame(404, $this->sendJson('GET', $this->path('items')));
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
    self::assertSame(401, $this->sendJson('POST', '/api/collection', null, ['name' => 'stray']));
    self::assertSame(401, $this->sendJson('GET', '/api/collections'));
  }

  #[Test]
  public function onlyTheOwnerRenamesACollection(): void {
    $this->bootCollection();
    $body = ['id' => $this->collection, 'name' => 'renamed'];

    self::assertSame(401, $this->sendJson('PATCH', '/api/collection', null, $body));
    self::assertSame(400, $this->sendJson('PATCH', '/api/collection', $this->nonOwnerToken, $body));
    self::assertSame('functional-collection', $this->ownerCollection()['name']);
    self::assertSame(200, $this->sendJson('PATCH', '/api/collection', $this->ownerToken, $body));
    self::assertSame('renamed', $this->ownerCollection()['name']);
  }

  #[Test]
  public function onlyTheOwnerDeletesACollection(): void {
    $this->bootCollection();
    $body = ['id' => $this->collection];

    self::assertSame(401, $this->sendJson('DELETE', '/api/collection', null, $body));
    self::assertSame(400, $this->sendJson('DELETE', '/api/collection', $this->nonOwnerToken, $body));
    self::assertSame($this->collection, $this->ownerCollection()['id']);
  }

  #[Test]
  public function onlyTheOwnerRemovesOrReordersItems(): void {
    $this->bootCollection();
    $item = $this->path('items/' . $this->image);
    $order = ['collectionId' => $this->collection, 'orderedItemIds' => [$this->image]];

    self::assertSame(401, $this->sendJson('DELETE', $item));
    self::assertSame(400, $this->sendJson('DELETE', $item, $this->nonOwnerToken));
    self::assertSame(401, $this->sendJson('PATCH', '/api/collection/items/order', null, $order));
    self::assertSame(400, $this->sendJson('PATCH', '/api/collection/items/order', $this->nonOwnerToken, $order));
    self::assertSame(204, $this->sendJson('PATCH', '/api/collection/items/order', $this->ownerToken, $order));
    self::assertSame([$this->image], \array_column($this->rows($this->path('items'), $this->ownerToken), 'itemId'));
  }

  #[Test]
  public function onlyTheOwnerSharesACollection(): void {
    $this->bootCollection();

    self::assertSame(401, $this->sendJson('POST', $this->path('share')));
    self::assertSame(400, $this->sendJson('POST', $this->path('share'), $this->nonOwnerToken));
    self::assertSame(201, $this->sendJson('POST', $this->path('share'), $this->ownerToken));
  }
}
