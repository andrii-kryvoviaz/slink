<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Slink\Shared\Infrastructure\Service\MercureServerSentEventPublisher;
use Tests\Integration\Http\Double\RecordingFeedPublisher;
use Tests\Integration\Http\DrivesQueues;

trait DrivesFeedDelivery {
  use DrivesQueues;

  private RecordingFeedPublisher $publisher;

  protected function recordFeedPublications(): void {
    $this->publisher = new RecordingFeedPublisher();
    static::getContainer()->set(MercureServerSentEventPublisher::class, $this->publisher);
  }

  protected function entityManager(): EntityManagerInterface {
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

    return $entityManager;
  }

  protected function connection(): Connection {
    return $this->entityManager()->getConnection();
  }

  protected function pending(): int {
    return $this->queued('feed');
  }

  protected function consumeOne(): void {
    self::assertGreaterThan(0, $this->pending());
    $this->work('feed', 1);
  }

  protected function assertPublished(string $event, string $imageId): void {
    $message = array_last($this->publisher->messages);
    self::assertNotNull($message);
    self::assertSame('feeds/explore', $message['topic']);
    self::assertTrue($message['private']);
    self::assertSame($event, $message['data']['event']);
    self::assertSame($event === 'resource_added' ? ['event', 'item', 'resource'] : ['event', 'resource'], array_keys($message['data']));
    self::assertSame($imageId, $message['data']['resource']['id']);
    if ($event === 'resource_removed') {
      self::assertEquals(['id' => $imageId, 'type' => 'image'], $message['data']['resource']);
      return;
    }
    self::assertSame('image', $message['data']['resource']['type']);
    self::assertArrayHasKey('media', $message['data']['resource']);
  }
}
