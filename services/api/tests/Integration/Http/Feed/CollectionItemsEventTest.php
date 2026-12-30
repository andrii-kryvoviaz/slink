<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\Image\DrivesFeedDelivery;
use Tests\Support\VideoFixtures;

#[Group('feed-delivery')]
final class CollectionItemsEventTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeedDelivery;
  use DrivesFeeds;
  use VideoFixtures;

  private string $token = '';
  private string $collection = '';
  private string $first = '';
  private string $second = '';

  protected function setUp(): void {
    parent::setUp();
    $this->recordFeedPublications();

    $this->createUser('collection-items-owner@local.test', 'collectionitemsowner', self::PASSWORD);
    $this->token = $this->login('collectionitemsowner', self::PASSWORD);
    $this->collection = $this->createCollection($this->token);
    $this->first = $this->image();
    $this->second = $this->image();
    $this->added($this->token, $this->collection, $this->first, $this->second);
  }

  private function image(): string {
    $this->database();

    return $this->uploadImage($this->token, false);
  }

  private function change(string $change): int {
    $loose = [$this->image(), $this->image(), $this->image()];
    $this->database();

    return match ($change) {
      'add a list' => $this->addToFeed($this->token, $this->collection, $loose),
      'remove a list' => $this->removeFromFeed($this->token, $this->collection, [$this->first, $this->second]),
      'add a batch' => $this->sendJson('POST', '/api/media/batch/collections', $this->token, ['ids' => $loose, 'add' => [$this->collection]]),
      'delete an image' => $this->sendJson('DELETE', '/api/media/' . $this->first, $this->token, ['preserveOnDisk' => false]),
      'delete a list' => $this->sendJson('POST', '/api/media/batch/delete', $this->token, ['ids' => [$this->first, $this->second]]),
      'move an image' => $this->moveItem($this->token, $this->collection, $this->itemOf($this->collection, $this->first), ['before' => $this->itemOf($this->collection, $this->second)]),
      default => $this->uploadInto($this->collection),
    };
  }

  private function uploadInto(string $collectionId): int {
    $this->client->request(
      'POST',
      '/api/media',
      ['collectionIds' => [$collectionId]],
      ['file' => $this->sampleImage()],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token],
    );

    return $this->client->getResponse()->getStatusCode();
  }

  private function collectionOfOneVideo(): string {
    $collection = $this->createCollection($this->token);
    $this->database();
    $this->added($this->token, $collection, $this->uploadVideo($this->token, $this->uploadedVideo('clip.mp4', 'video/mp4')));
    self::assertSame(1, $this->queued('posters'));

    return $collection;
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function delivered(): array {
    $this->publisher->messages = [];

    while ($this->pending() > 0) {
      $this->consumeOne();
    }

    return \array_column($this->publisher->messages, 'data');
  }

  #[Test]
  #[TestWith(['add a list'])]
  #[TestWith(['remove a list'])]
  #[TestWith(['add a batch'])]
  #[TestWith(['delete an image'])]
  #[TestWith(['delete a list'])]
  #[TestWith(['move an image'])]
  #[TestWith(['upload'])]
  public function changingTheImagesOfACollectionOnExploreAnnouncesItOnceWithANewCover(string $change): void {
    $this->database();
    $this->added($this->token, 'explore', $this->collection);
    $before = $this->delivered()[0]['resource']['collection']['coverUrl'] ?? null;

    $this->assertSucceeded($this->change($change));
    $events = $this->delivered();

    self::assertSame(['resource_updated'], \array_column($events, 'event'));
    self::assertSame($this->collection, $events[0]['resource']['id']);
    self::assertNotSame($before, $events[0]['resource']['collection']['coverUrl']);
  }

  #[Test]
  #[TestWith(['add a list'])]
  #[TestWith(['remove a list'])]
  #[TestWith(['add a batch'])]
  #[TestWith(['delete an image'])]
  #[TestWith(['move an image'])]
  #[TestWith(['upload'])]
  public function changingTheImagesOfAnUnpublishedCollectionAnnouncesNothing(string $change): void {
    $this->assertSucceeded($this->change($change));

    self::assertSame([], $this->delivered());
  }

  #[Test]
  public function aCollectionOnExploreIsAnnouncedWithItsCoverOnceThePosterOfItsVideoIsReady(): void {
    $collection = $this->collectionOfOneVideo();
    $this->added($this->token, 'explore', $collection);
    self::assertNull($this->delivered()[0]['resource']['collection']['coverUrl']);

    $this->makePosters();
    $events = $this->delivered();

    self::assertSame(['resource_updated'], \array_column($events, 'event'));
    self::assertSame($collection, $events[0]['resource']['id']);
    self::assertIsString($events[0]['resource']['collection']['coverUrl']);
  }

  #[Test]
  public function aPosterReadyInAnUnpublishedCollectionAnnouncesNothing(): void {
    $collection = $this->collectionOfOneVideo();
    [$video] = $this->listed($collection);

    $this->makePosters();
    $this->delivered();

    self::assertNotContains('feeds/explore', \array_column($this->publisher->messages, 'topic'));
    self::assertSame([['topic' => 'posters/' . $video, 'data' => ['id' => $video, 'poster' => 'ready'], 'private' => true]], $this->publisher->messages);
    self::assertNotSame('', $this->coverOf($this->token, $collection));
  }

  #[Test]
  public function deletingACollectionOnExploreAnnouncesOnlyItsRemoval(): void {
    $this->database();
    $this->added($this->token, 'explore', $this->collection);
    $this->delivered();

    $this->assertSucceeded($this->sendJson('DELETE', '/api/collections/' . $this->collection, $this->token, ['deleteMedia' => true]));

    self::assertSame(['resource_removed'], \array_column($this->delivered(), 'event'));
  }
}
