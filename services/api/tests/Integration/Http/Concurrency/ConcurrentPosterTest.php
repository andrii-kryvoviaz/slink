<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Concurrency;

use PHPUnit\Framework\Attributes\Test;
use Slink\Feed\Domain\Event\CollectionsWereChanged;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Video\Infrastructure\Message\PosterRequested;
use Slink\Video\Infrastructure\MessageHandler\PosterRequestedHandler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Image\DrivesFeedDelivery;
use Tests\Support\VideoFixtures;

final class ConcurrentPosterTest extends ConcurrentRequestTestCase {
  use DrivesFeedDelivery;
  use DrivesFeeds;
  use VideoFixtures;

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();

    $this->token = $this->actor('owner');
  }

  #[Test]
  public function anEditIsSavedWhenThePosterBecomesReadyMeanwhile(): void {
    $id = $this->video(false);

    $this->beforeTheNextFlush(function () use ($id): void {
      $handler = $this->independentContainer()->get(PosterRequestedHandler::class);
      self::assertInstanceOf(PosterRequestedHandler::class, $handler);
      $handler(new PosterRequested($id));
      self::assertTrue($this->hasPoster($id));
    });

    $status = $this->sendJson('PATCH', '/api/media/' . $id, $this->token, ['description' => 'my clip']);

    self::assertContains($status, [200, 204], $this->responseBytes());
    self::assertSame('my clip', $this->imageColumn($id, 'description'));
    self::assertTrue($this->hasPoster($id));
  }

  #[Test]
  public function aPosterBecomesReadyAtOnceWhenTheVideoIsEditedMeanwhile(): void {
    $id = $this->video(false);
    $tag = $this->createTag($this->token, 'clips');

    $this->afterTheNextLoadOf(MediaView::class, function () use ($id, $tag): void {
      $this->write('PATCH', '/api/media/' . $id, ['description' => 'my clip']);
      $this->write('POST', \sprintf('/api/media/%s/tags/%s', $id, $tag));
      $this->write('POST', '/api/feeds/explore/items', ['resourceIds' => [$id]]);
    });

    $this->makePosters();

    self::assertSame(0, $this->queued('posters'));
    self::assertTrue($this->hasPoster($id));
    self::assertSame('my clip', $this->imageColumn($id, 'description'));
    self::assertSame([$tag], $this->connection()->fetchFirstColumn('SELECT tag_id FROM resource_tag WHERE resource_id = ?', [$id]));
    self::assertSame(200, $this->apiRequest('GET', '/api/media/' . $id, $this->token));
    $resource = $this->responsePayload();
    self::assertTrue($resource['isPublic']);
    self::assertSame('ready', $resource['media']['poster']);
  }

  #[Test]
  public function aPublicVideoIsAnnouncedOnceItsPosterIsReady(): void {
    $id = $this->video(true);
    $this->consume('feed');
    $this->publisher->messages = [];

    $this->makePosters();
    $this->consume('feed');

    $events = \array_column($this->publisher->messages, 'data');
    self::assertSame(['resource_updated'], \array_column($events, 'event'));
    self::assertSame($id, $events[0]['resource']['id']);
    self::assertSame('ready', $events[0]['resource']['media']['poster']);
  }

  #[Test]
  public function aPrivateVideoIsNotAnnouncedWhenItsPosterIsReady(): void {
    $id = $this->video(false);

    $this->makePosters();
    $this->consume('feed');

    self::assertTrue($this->hasPoster($id));
    self::assertSame([], $this->announced());
    self::assertSame([['topic' => 'posters/' . $id, 'data' => ['id' => $id, 'poster' => 'ready'], 'private' => true]], $this->publisher->messages);
  }

  #[Test]
  public function aReadyPosterIsToldOnTheTopicOfItsVideoAndAgainAfterAFailedDelivery(): void {
    $id = $this->video(false);
    $this->makePosters();

    $this->publisher->fail = true;
    $this->consume('feed');

    self::assertSame([], $this->publisher->messages);
    self::assertSame(1, $this->pending());

    $this->publisher->fail = false;
    $this->hasten('feed');
    $this->consume('feed');

    self::assertSame([['topic' => 'posters/' . $id, 'data' => ['id' => $id, 'poster' => 'ready'], 'private' => true]], $this->publisher->messages);
    self::assertSame(0, $this->pending());
  }

  #[Test]
  public function twoWorkersOnOneVideoAnnounceItsPosterOnce(): void {
    $id = $this->video(false);
    $collection = $this->published($id);

    $this->afterTheNextLoadOf(MediaView::class, function () use ($id): void {
      $handler = $this->independentContainer()->get(PosterRequestedHandler::class);
      self::assertInstanceOf(PosterRequestedHandler::class, $handler);
      $handler(new PosterRequested($id));
      self::assertTrue($this->hasPoster($id));
    });

    $this->makePosters();
    $this->consume('feed');

    self::assertTrue($this->hasPoster($id));
    self::assertSame(200, $this->apiRequest('GET', '/api/media/' . $id . '.webp', $this->token));
    self::assertSame([$collection], $this->announced());
    self::assertCount(1, \array_keys(\array_column($this->publisher->messages, 'topic'), 'posters/' . $id, true));
    self::assertSame(0, $this->queued('posters'));
  }

  #[Test]
  public function aPosterIsNotStoredWhenItsCollectionsCannotBeAnnounced(): void {
    $id = $this->video(false);
    $collection = $this->published($id);
    $this->failOnce(CollectionsWereChanged::class);

    $this->consume('posters');

    self::assertFalse($this->hasPoster($id));
    self::assertSame(0, $this->pending());

    $this->hasten('posters');
    $this->consume('posters');
    $this->consume('feed');

    self::assertTrue($this->hasPoster($id));
    self::assertSame([$collection], $this->announced());
  }

  private function published(string $id): string {
    $collection = $this->createCollection($this->token);

    foreach ([$collection => [$id], 'explore' => [$collection]] as $feed => $ids) {
      $this->added($this->token, $feed, ...$ids);
    }

    $this->entityManager()->clear();
    $this->consume('feed');
    $this->publisher->messages = [];

    return $collection;
  }

  /**
   * @param class-string $event
   */
  private function failOnce(string $event): void {
    $failures = 1;
    $dispatcher = static::getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    $dispatcher->addListener($event, static function () use (&$failures): void {
      if ($failures-- > 0) {
        throw new \RuntimeException('The queue is not reachable.');
      }
    }, 1);
  }

  /**
   * @return list<string>
   */
  private function announced(): array {
    $events = \array_filter($this->publisher->messages, static fn (array $message): bool => $message['topic'] === 'feeds/explore');

    return \array_column(\array_column(\array_column($events, 'data'), 'resource'), 'id');
  }

  private function video(bool $isPublic): string {
    $fields = [];

    if ($isPublic) {
      $fields['isPublic'] = 'true';
    }

    return $this->uploadVideo($this->token, $this->uploadedVideo('clip.mp4', 'video/mp4'), $fields);
  }

  private function hasPoster(string $id): bool {
    return $this->connection()->fetchOne("SELECT json_extract(kind, '$.poster') FROM media WHERE uuid = ?", [$id]) === 'ready';
  }

  /**
   * @param array<mixed>|null $body
   */
  private function write(string $method, string $path, ?array $body = null): void {
    $answer = $this->requestFromAnotherKernel($method, $path, $this->token, $body);
    self::assertContains($answer['status'], [200, 201, 204], $answer['body']);
  }
}
