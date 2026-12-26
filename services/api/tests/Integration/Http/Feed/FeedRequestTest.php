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

  private function oldRoute(string $method, string $token, string $imageId): int {
    $this->database();

    return $this->sendJson($method, \sprintf('/api/collection/%s/items/%s', $this->collection, $imageId), $token);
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
  public function aMalformedEntryIsABadRequest(string $method, array $entries): void {
    $before = $this->everyItem();

    self::assertSame(400, $this->sendJson(
      $method,
      \sprintf('/api/feeds/%s/items', $this->collection),
      $this->ownerToken,
      ['resourceIds' => [$this->held, ...$entries]],
    ), (string) $this->client->getResponse()->getContent());
    self::assertSame($before, $this->everyItem());
  }

  #[Test]
  #[TestWith(['abc'])]
  #[TestWith([self::UNKNOWN_ID])]
  public function theOldRouteFindsNoImageForAnUnknownId(string $imageId): void {
    self::assertSame(404, $this->oldRoute('POST', $this->ownerToken, $imageId));
  }

  #[Test]
  public function theOldRouteRemovesAnImageAgainWithoutAnError(): void {
    $loose = $this->uploadImage($this->ownerToken, false);

    foreach ([$loose, self::UNKNOWN_ID] as $absent) {
      self::assertSame(204, $this->oldRoute('DELETE', $this->ownerToken, $absent));
      self::assertSame([$this->held], $this->listed($this->collection));
    }

    foreach (['first', 'repeated'] as $removal) {
      self::assertSame(204, $this->oldRoute('DELETE', $this->ownerToken, $this->held), $removal);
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
      self::assertSame(400, $this->oldRoute('POST', $this->nonOwnerToken, $imageId));
      self::assertSame(400, $this->oldRoute('DELETE', $this->nonOwnerToken, $imageId));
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
