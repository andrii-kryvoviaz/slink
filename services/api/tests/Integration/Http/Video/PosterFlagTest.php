<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\DrivesQueues;
use Tests\Integration\Http\HttpTestCase;

final class PosterFlagTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesQueues;
  use PostsVideos;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  /** @var array{ready: string, pending: string, image: string, collection: string} */
  private array $ids;

  protected function setUp(): void {
    parent::setUp();

    $this->ownerToken = $this->actor('owner');
    $this->nonOwnerToken = $this->actor('nonOwner');

    $ready = $this->storedVideo('red.mp4', $this->ownerToken);
    $this->makePosters();
    $pending = $this->storedVideo('blue.mp4', $this->ownerToken);
    $image = $this->uploadImage($this->ownerToken, false);
    $collection = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, $collection, $image);

    $this->ids = ['ready' => $ready, 'pending' => $pending, 'image' => $image, 'collection' => $collection];
  }

  #[Test]
  public function aShareTellsWhetherTheVideoHasItsPoster(): void {
    foreach (['ready', 'pending', 'image'] as $name) {
      $this->connection();
      $this->publishShare($this->ownerToken, $this->createImageShare($this->ownerToken, $this->ids[$name]));
    }

    $this->connection();
    $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $this->ids['collection']));
    $this->connection();
    $blocks = \array_column(\array_column($this->rows('/api/shares', $this->ownerToken), 'shareable'), null, 'id');

    $media = ['id', 'name', 'previewUrl', 'format', 'width', 'height'];
    $this->assertFlags($blocks, $media, ['id', 'name', 'previewUrl']);

    foreach (['ready', 'pending'] as $name) {
      self::assertSame(\sprintf('/media/%s.webp', $this->ids[$name]), $blocks[$this->ids[$name]]['previewUrl'], $name);
    }
  }

  #[Test]
  public function aNotificationTellsWhetherTheVideoHasItsPoster(): void {
    $media = \array_diff_key($this->ids, ['collection' => true]);
    $this->added($this->ownerToken, 'explore', ...\array_values($media));

    foreach ($media as $id) {
      $this->connection();
      self::assertSame(201, $this->sendJson('POST', \sprintf('/api/media/%s/bookmark', $id), $this->nonOwnerToken), $this->answer());
    }

    $this->notifyOf($this->ids['collection']);
    $this->connection();
    $blocks = \array_column(\array_column($this->rows('/api/notifications', $this->ownerToken), 'reference'), null, 'id');

    $keys = ['id', 'type', 'fileName', 'title', 'link', 'previewUrl'];
    $this->assertFlags($blocks, $keys, $keys);

    foreach (['ready', 'pending'] as $name) {
      self::assertStringStartsWith(\sprintf('/media/%s.webp?', $this->ids[$name]), $blocks[$this->ids[$name]]['previewUrl'], $name);
    }
  }

  private function notifyOf(string $resourceId): void {
    $connection = $this->connection();
    $notification = $connection->fetchAssociative('SELECT * FROM notification LIMIT 1');
    self::assertIsArray($notification);
    $connection->insert('notification', [...$notification, 'uuid' => ID::generate()->toString(), 'resource_id' => $resourceId]);
  }

  /**
   * @param array<string, array<string, mixed>> $blocks
   * @param list<string> $media
   * @param list<string> $collection
   */
  private function assertFlags(array $blocks, array $media, array $collection): void {
    self::assertCount(\count($this->ids), $blocks);

    foreach (['ready', 'pending'] as $name) {
      $block = $blocks[$this->ids[$name]];
      self::assertSame([...$media, 'poster'], \array_keys($block), $name);
      self::assertSame($name, $block['poster']);
    }

    self::assertSame($media, \array_keys($blocks[$this->ids['image']]));
    self::assertSame($collection, \array_keys($blocks[$this->ids['collection']]));
  }
}
