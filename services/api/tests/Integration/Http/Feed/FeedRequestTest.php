<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1221')]
final class FeedRequestTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $collection = '';
  private string $held = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('feed-request-owner@local.test', 'feedrequestowner', self::PASSWORD);
    $this->createUser('feed-request-non-owner@local.test', 'feedrequestnonowner', self::PASSWORD);
    $this->ownerToken = $this->login('feedrequestowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('feedrequestnonowner', self::PASSWORD);
    $this->collection = $this->createCollection($this->ownerToken);
    $this->held = $this->uploadImage($this->ownerToken, false);
    $this->added($this->ownerToken, $this->collection, $this->held);
  }

  private function listRoute(string $method, string $token, string $imageId): int {
    $this->database();

    return $this->sendJson($method, \sprintf('/api/feeds/%s/items', $this->collection), $token, ['resourceIds' => [$imageId]]);
  }

  /**
   * @return array{processed: list<string>, failed: list<array{id: string, reason: string}>}
   */
  private function unknown(string $imageId): array {
    return ['processed' => [], 'failed' => [['id' => $imageId, 'reason' => 'not_found']]];
  }

  /**
   * @param list<mixed> $entries
   */
  #[Test]
  #[TestWith(['POST', [1]])]
  #[TestWith(['POST', ['abc']])]
  #[TestWith(['POST', ['']])]
  #[TestWith(['POST', [null]])]
  #[TestWith(['POST', [['abc']]])]
  #[TestWith(['DELETE', [1]])]
  #[TestWith(['DELETE', ['abc']])]
  #[TestWith(['DELETE', [null]])]
  public function aMalformedEntryNamesTheField(string $method, array $entries): void {
    $before = $this->everyItem();

    self::assertSame(422, $this->sendJson(
      $method,
      \sprintf('/api/feeds/%s/items', $this->collection),
      $this->ownerToken,
      ['resourceIds' => [$this->held, ...$entries]],
    ), (string) $this->client->getResponse()->getContent());
    self::assertSame(['resourceIds[1]'], $this->violatedProperties());
    self::assertSame($before, $this->everyItem());
  }

  /**
   * @param list<string>|null $ids
   */
  #[Test]
  #[TestWith(['POST', 'items', []])]
  #[TestWith(['DELETE', 'items', []])]
  #[TestWith(['POST', 'items', null])]
  #[TestWith(['DELETE', 'items', null])]
  #[TestWith(['POST', 'groups', []])]
  #[TestWith(['POST', 'groups', null])]
  public function anEmptyOrMissingListNamesTheField(string $method, string $kind, ?array $ids): void {
    $field = ['items' => 'resourceIds', 'groups' => 'itemIds'][$kind];
    $body = ['name' => 'Trip'];

    if ($ids !== null) {
      $body[$field] = $ids;
    }

    foreach ([$this->collection, 'explore'] as $feedId) {
      self::assertSame(422, $this->sendJson($method, \sprintf('/api/feeds/%s/%s', $feedId, $kind), $this->ownerToken, $body));
      self::assertSame([$field], $this->violatedProperties());
    }
  }

  #[Test]
  public function aMalformedEntryOfAGroupNamesTheField(): void {
    $path = \sprintf('/api/feeds/%s/groups', $this->collection);

    self::assertSame(422, $this->sendJson('POST', $path, $this->ownerToken, ['name' => 'Trip', 'itemIds' => ['abc']]));
    self::assertSame(['itemIds[0]'], $this->violatedProperties());
  }

  #[Test]
  public function theFeedInTheAddressWinsOverOneInTheBody(): void {
    $other = $this->createCollection($this->ownerToken);
    $image = $this->uploadImage($this->ownerToken, false);
    $path = \sprintf('/api/feeds/%s/items', $this->collection);
    $this->database();

    self::assertSame(201, $this->sendJson('POST', $path, $this->ownerToken, ['feedId' => $other, 'resourceIds' => [$image]]));
    self::assertEqualsCanonicalizing([$this->held, $image], $this->listed($this->collection));
    self::assertSame([], $this->listed($other));
  }

  #[Test]
  #[TestWith(['POST', 'x'])]
  #[TestWith(['POST', null])]
  #[TestWith(['POST', 1])]
  #[TestWith(['DELETE', 'x'])]
  #[TestWith(['DELETE', null])]
  public function anythingButAListOfIdsNamesTheField(string $method, mixed $value): void {
    $path = \sprintf('/api/feeds/%s/items', $this->collection);

    self::assertSame(422, $this->sendJson($method, $path, $this->ownerToken, ['resourceIds' => $value]), (string) $this->client->getResponse()->getContent());
    self::assertSame(['resourceIds'], $this->violatedProperties());
    self::assertSame([$this->held], $this->listed($this->collection));
  }

  #[Test]
  #[TestWith(['"text"'])]
  #[TestWith(['1'])]
  #[TestWith(['true'])]
  #[TestWith(['0'])]
  public function aBodyThatIsNotAnObjectIsABadRequest(string $body): void {
    $path = \sprintf('/api/feeds/%s/items', $this->collection);

    self::assertSame(400, $this->apiRequest('DELETE', $path, $this->ownerToken, ['CONTENT_TYPE' => 'application/json'], $body), (string) $this->client->getResponse()->getContent());
    self::assertSame(400, $this->apiRequest('POST', '/api/auth/login', null, ['CONTENT_TYPE' => 'application/json'], $body));
    self::assertSame([$this->held], $this->listed($this->collection));
  }

  #[Test]
  #[TestWith([self::UNKNOWN_ID])]
  public function anAddOfAnUnknownImageFailsForThatImage(string $imageId): void {
    self::assertSame(201, $this->listRoute('POST', $this->ownerToken, $imageId));
    self::assertSame($this->unknown($imageId), $this->responsePayload());
  }

  #[Test]
  public function aRemovalOfAnAbsentEntryChangesNothing(): void {
    $loose = $this->uploadImage($this->ownerToken, false);

    self::assertSame(200, $this->listRoute('DELETE', $this->ownerToken, $loose));
    self::assertSame(['processed' => [$loose], 'failed' => []], $this->responsePayload());
    self::assertSame([$this->held], $this->listed($this->collection));
    self::assertSame(200, $this->listRoute('DELETE', $this->ownerToken, self::UNKNOWN_ID));
    self::assertSame($this->unknown(self::UNKNOWN_ID), $this->responsePayload());
    self::assertSame([$this->held], $this->listed($this->collection));

    foreach (['first', 'repeated'] as $removal) {
      self::assertSame(200, $this->listRoute('DELETE', $this->ownerToken, $this->held), $removal);
      self::assertSame(['processed' => [$this->held], 'failed' => []], $this->responsePayload(), $removal);
      self::assertSame([], $this->listed($this->collection), $removal);
    }
  }

  #[Test]
  public function aNonOwnerIsRefusedWhateverTheEntry(): void {
    $loose = $this->uploadImage($this->ownerToken, false);
    $heldItem = $this->itemOf($this->collection, $this->held);

    foreach ([$this->held, $loose, self::UNKNOWN_ID] as $imageId) {
      self::assertSame(403, $this->addToFeed($this->nonOwnerToken, $this->collection, [$imageId]));
      self::assertSame(403, $this->removeFromFeed($this->nonOwnerToken, $this->collection, [$imageId]));
      self::assertSame(403, $this->listRoute('POST', $this->nonOwnerToken, $imageId));
      self::assertSame(403, $this->listRoute('DELETE', $this->nonOwnerToken, $imageId));
    }

    self::assertSame(403, $this->moveItem($this->nonOwnerToken, $this->collection, self::UNKNOWN_ID, ['before' => $heldItem]));
    self::assertSame(403, $this->moveItem($this->nonOwnerToken, $this->collection, $heldItem, ['after' => self::UNKNOWN_ID]));
    self::assertSame([$this->held], $this->listed($this->collection));
  }

  #[Test]
  public function aMoveMarksTheCollectionAsUpdated(): void {
    $image = $this->uploadImage($this->ownerToken, false);
    $this->added($this->ownerToken, $this->collection, $image);
    $moved = $this->itemOf($this->collection, $this->held);
    $anchor = $this->itemOf($this->collection, $image);
    $updatedAt = 'SELECT updated_at FROM collection WHERE uuid = ?';
    self::assertNull($this->database()->fetchOne($updatedAt, [$this->collection]));

    $this->assertSucceeded($this->moveItem($this->ownerToken, $this->collection, $moved, ['before' => $anchor]));

    self::assertNotNull($this->database()->fetchOne($updatedAt, [$this->collection]));
  }
}
