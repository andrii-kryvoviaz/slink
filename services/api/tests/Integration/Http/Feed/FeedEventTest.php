<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Feed\Application\Service\Explore;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\Image\DrivesFeedDelivery;

#[Group('feed-delivery')]
#[Group('sc-1222')]
#[Group('sc-1713')]
final class FeedEventTest extends HttpTestCase {
  use DrivesFeedDelivery;

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();

    $this->recordFeedPublications();
    $this->createUser('feed-event-owner@local.test', 'feedeventowner', self::PASSWORD);
    $this->token = $this->login('feedeventowner', self::PASSWORD);
  }

  #[Test]
  public function publishingEditingAndHidingAnImageAnnouncesResourceEvents(): void {
    $imageId = $this->uploadImage($this->token, false);

    $this->addToExplore($this->token, $imageId);
    $this->consumeAll();
    $this->assertPublished('resource_added', $imageId);
    self::assertSame($this->explorePlacement($imageId), $this->latestPlacement());

    $this->change('PATCH', '/api/media/' . $imageId, ['description' => 'edited caption']);
    $this->consumeAll();
    $this->assertPublished('resource_updated', $imageId);
    self::assertSame('edited caption', $this->latestResource()['description'] ?? null);

    $this->removeFromExplore($this->token, $imageId);
    $this->consumeAll();
    $this->assertPublished('resource_removed', $imageId);

    self::assertSame(
      ['resource_added', 'resource_updated', 'resource_removed'],
      \array_map(static fn (array $message): mixed => $message['data']['event'], $this->publisher->messages),
    );
  }

  #[Test]
  public function eventsCarryTheTextAsTyped(): void {
    $text = 'Don\'t <b>"x"</b> &lt; &amp;';
    $imageId = $this->uploadImage($this->token, true);
    $collectionId = $this->createCollection($this->token);
    $this->addToExplore($this->token, $collectionId);
    $this->consumeAll();

    $this->change('PATCH', '/api/media/' . $imageId, ['description' => $text, 'alt' => $text]);
    $this->consumeAll();
    $image = $this->latestResource();

    $this->change('PATCH', '/api/collections/' . $collectionId, ['name' => $text, 'description' => $text]);
    $this->consumeAll();
    $collection = $this->latestResource();

    self::assertSame([$text, $text], [$image['description'], $image['media']['alt'] ?? null]);
    self::assertSame([$text, $text], [$collection['description'], $collection['collection']['name'] ?? null]);
  }

  #[Test]
  public function aCollectionInExploreAnnouncesTheSameEvents(): void {
    $collectionId = $this->createCollection($this->token);
    $this->consumeAll();
    self::assertSame([], $this->publisher->messages);
    $explore = static::getContainer()->get(Explore::class);
    self::assertInstanceOf(Explore::class, $explore);

    $explore->add(ID::fromString($collectionId));
    $this->entityManager()->flush();
    self::assertSame(1, $this->countRowsByColumn('item', 'resource_id', $collectionId));
    $this->consumeAll();

    $this->assertEvent('resource_added', $collectionId);
    $added = $this->latestResource();
    self::assertSame('collection', $added['type']);
    self::assertSame('functional-collection', $added['collection']['name'] ?? null);
    self::assertArrayNotHasKey('media', $added);
    self::assertArrayNotHasKey('isBookmarked', $added);

    $this->change('PATCH', \sprintf('/api/collections/%s', $collectionId), ['name' => 'renamed']);
    $this->consumeAll();
    $this->assertEvent('resource_updated', $collectionId);
    self::assertSame('renamed', $this->latestResource()['collection']['name'] ?? null);

    $this->change('DELETE', \sprintf('/api/collections/%s', $collectionId), []);
    $this->consumeAll();
    $this->assertEvent('resource_removed', $collectionId);
    self::assertEquals(['id' => $collectionId, 'type' => 'collection'], $this->latestResource());

    foreach ($this->publisher->messages as $message) {
      self::assertStringStartsWith('resource_', (string) $message['data']['event']);
    }
  }

  /**
   * @param array<string, mixed> $body
   */
  private function change(string $method, string $path, array $body): void {
    $this->entityManager()->clear();
    self::assertContains(
      $this->sendJson($method, $path, $this->token, $body),
      [200, 201, 204],
      (string) $this->client->getResponse()->getContent(),
    );
  }

  private function consumeAll(): void {
    while ($this->pending() > 0) {
      $this->consumeOne();
    }
  }

  private function assertEvent(string $event, string $id): void {
    $message = \array_last($this->publisher->messages);
    self::assertNotNull($message);
    self::assertSame('feeds/explore', $message['topic']);
    self::assertTrue($message['private']);
    self::assertSame($event, $message['data']['event']);
    self::assertSame($id, $message['data']['resource']['id']);
    self::assertSame(
      $event === 'resource_added' ? ['event', 'item', 'resource'] : ['event', 'resource'],
      \array_keys($message['data']),
    );
  }

  /**
   * @return array<string, mixed>
   */
  private function latestPlacement(): array {
    $message = \array_last($this->publisher->messages);
    self::assertNotNull($message);

    return $message['data']['item'] ?? [];
  }

  /**
   * @return array<string, mixed>
   */
  private function explorePlacement(string $resourceId): array {
    $feeds = static::getContainer()->get(FeedRepositoryInterface::class);
    self::assertInstanceOf(FeedRepositoryInterface::class, $feeds);
    $items = static::getContainer()->get(ItemRepositoryInterface::class);
    self::assertInstanceOf(ItemRepositoryInterface::class, $items);
    $item = $items->findByResource($feeds->explore()->getUuid(), $resourceId);
    self::assertNotNull($item);

    return [
      'id' => $item->getUuid(),
      'position' => $item->getPosition()->value,
      'addedAt' => [
        'formattedDate' => $item->getAddedAt()->getDateString(),
        'timestamp' => $item->getAddedAt()->getUnixTimeStamp(),
      ],
    ];
  }

  /**
   * @return array<string, mixed>
   */
  private function latestResource(): array {
    $message = \array_last($this->publisher->messages);
    self::assertNotNull($message);

    return $message['data']['resource'];
  }
}
