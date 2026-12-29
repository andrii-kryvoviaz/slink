<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Collection;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\Voter\AccessTestCase;

final class CollectionAnswerTest extends AccessTestCase {
  use DrivesContracts;

  private const array KEYS = ['id', 'type', 'owner', 'isPublic', 'views', 'createdAt', 'updatedAt', 'description', 'collection'];

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
  }

  private function path(string $collectionId): string {
    return \sprintf('/api/collections/%s', $collectionId);
  }

  /**
   * @param array<string, mixed>|null $body
   * @return array<string, mixed>
   */
  private function collection(string $method, string $path, ?string $token, ?array $body = null): array {
    $this->forgetLoadedRows();
    self::assertContains(
      $this->sendJson($method, $path, $token, $body),
      [200, 201],
      (string) $this->client->getResponse()->getContent(),
    );
    /** @var array<string, mixed> $collection */
    $collection = $this->responsePayload()['data'];

    return $collection;
  }

  /**
   * @return array<string, mixed>
   */
  private function listed(): array {
    $this->forgetLoadedRows();
    $rows = $this->rows('/api/collections', $this->ownerToken);
    self::assertCount(1, $rows);

    return $rows[0];
  }

  #[Test]
  public function everyRouteAnswersTheResourceShape(): void {
    $created = $this->collection('POST', '/api/collections', $this->ownerToken, ['name' => 'harbour', 'description' => 'boats']);
    self::assertSame(self::KEYS, \array_keys($created));
    self::assertSame('collection', $created['type']);
    self::assertSame('boats', $created['description']);
    self::assertSame(['name' => 'harbour', 'coverUrl' => null, 'itemCount' => 0], $created['collection']);
    self::assertIsArray($created['owner']);
    self::assertSame($this->ownerId, $created['owner']['id']);
    self::assertIsString($created['id']);

    $this->addImageToCollection($this->ownerToken, $created['id'], $this->uploadImage($this->ownerToken, false));
    $renamed = $this->collection('PATCH', $this->path($created['id']), $this->ownerToken, ['name' => 'pier']);
    self::assertSame(self::KEYS, \array_keys($renamed));
    self::assertIsArray($renamed['collection']);
    self::assertSame(['pier', 1], [$renamed['collection']['name'], $renamed['collection']['itemCount']]);

    $read = $this->collection('GET', $this->path($created['id']), $this->ownerToken);
    self::assertSame($renamed, $read);
    self::assertSame($read, $this->listed());
  }

  #[Test]
  public function theShareIsAnsweredToTheOwnerOfASingleCollection(): void {
    $collectionId = $this->collectionWith($this->uploadImage($this->ownerToken, false));
    self::assertArrayNotHasKey('sharing', $this->collection('GET', $this->path($collectionId), $this->ownerToken));
    $shareId = $this->publishedCollectionShare($collectionId);

    foreach (['GET' => null, 'PATCH' => ['name' => 'pier']] as $method => $body) {
      $sharing = $this->collection($method, $this->path($collectionId), $this->ownerToken, $body)['sharing'] ?? null;
      self::assertIsArray($sharing, $method);
      self::assertSame($shareId, $sharing['shareId'], $method);
    }

    self::assertArrayNotHasKey('sharing', $this->listed());
    self::assertArrayNotHasKey('sharing', $this->collection('GET', $this->path($collectionId), $this->nonOwnerToken));
    self::assertArrayNotHasKey('sharing', $this->collection('GET', $this->path($collectionId), null));
  }

  #[Test]
  #[TestWith(['owner', 2])]
  #[TestWith(['nonOwner', 1])]
  #[TestWith(['guest', 1])]
  public function aSharedCollectionCountsWhatItsViewerIsListed(string $actor, int $count): void {
    $collectionId = $this->sharedCollectionWith($this->uploadImage($this->ownerToken, false));
    $this->seedCollectionItem($collectionId, $this->uploadImage($this->bootAdministrator(), false));
    $token = ['owner' => $this->ownerToken, 'nonOwner' => $this->nonOwnerToken, 'guest' => null][$actor];

    $collection = $this->collection('GET', $this->path($collectionId), $token)['collection'];
    self::assertIsArray($collection);
    self::assertSame($count, $collection['itemCount']);

    $this->forgetLoadedRows();
    $feed = $this->read(\sprintf('/api/feeds/%s/items', $collectionId), $token);
    self::assertIsArray($feed['meta']);
    self::assertSame($count, $feed['meta']['total']);
  }
}
