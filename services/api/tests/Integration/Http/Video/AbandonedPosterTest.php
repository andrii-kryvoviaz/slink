<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Video\Infrastructure\Message\PosterRequested;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Tests\Integration\Http\Double\FaultyStorage;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\FaultKernel;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\Image\DrivesFeedDelivery;
use Tests\Integration\Http\SwitchesKernels;
use Tests\Support\VideoFixtures;

final class AbandonedPosterTest extends HttpTestCase {
  use DrivesFeedDelivery;
  use DrivesFeeds;
  use SwitchesKernels;
  use VideoFixtures;

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();
    $this->useKernel(FaultKernel::class);
    $this->recordFeedPublications();
    $this->token = $this->actor('owner');
  }

  protected function tearDown(): void {
    FaultyStorage::$failures = 0;
    static::$class = null;
    parent::tearDown();
  }

  #[Test]
  #[TestWith(['frameless.mp4', 1], 'no usable frame')]
  #[TestWith(['red.mp4', 3], 'every try failed')]
  public function aPosterGivenUpForGoodIsToldOnItsTopicAndNeverOnExplore(string $fixture, int $tries): void {
    $id = $this->published($fixture);
    FaultyStorage::$failures = 3;

    foreach (\range(1, $tries) as $try) {
      self::assertSame('pending', $this->poster($id), 'Gave up before try ' . $try);
      self::assertSame(0, $this->pending());
      $this->tryNow();
    }

    self::assertSame('none', $this->poster($id));
    self::assertSame(0, $this->queued('posters'));
    self::assertSame(1, $this->pending());
    $this->consume('feed');
    self::assertSame([self::told($id, 'none')], $this->publisher->messages);
  }

  #[Test]
  public function aPosterGivenUpBecomesReadyWhenItsMessageRunsAgain(): void {
    $id = $this->published('red.mp4');
    FaultyStorage::$failures = 3;

    foreach (\range(1, 3) as $ignored) {
      $this->tryNow();
    }

    self::assertSame('none', $this->poster($id));
    $this->consume('feed');
    $this->publisher->messages = [];

    $message = $this->connection()->fetchOne("SELECT id FROM messenger_messages WHERE queue_name = 'failed'");
    $this->console(['command' => 'messenger:failed:retry', 'id' => [(string) $message], '--force' => true]);

    self::assertSame('ready', $this->poster($id));
    $this->consume('feed');
    self::assertContainsEquals(self::told($id, 'ready'), $this->publisher->messages);
    self::assertContains('feeds/explore', \array_column($this->publisher->messages, 'topic'));
  }

  #[Test]
  #[TestWith(["UPDATE media SET kind = json_set(kind, '$.poster', 'ready')", 'ready'], 'made by another worker')]
  #[TestWith(['DELETE FROM media', null], 'deleted')]
  #[TestWith(["UPDATE media SET kind = json_set(kind, '$.width', NULL)", 'pending'], 'damaged')]
  public function givingUpChangesNothingForAVideoThatNoLongerWaits(string $meanwhile, ?string $poster): void {
    $id = $this->published('red.mp4');
    $this->connection()->executeStatement($meanwhile);
    $dispatcher = static::getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

    $dispatcher->dispatch(new WorkerMessageFailedEvent(
      new Envelope(new PosterRequested($id)),
      'posters',
      new \RuntimeException('The video has no usable frame.'),
    ));

    self::assertSame($poster, $this->poster($id));
    self::assertSame(0, $this->pending());
  }

  private function published(string $fixture): string {
    $id = $this->uploadVideo($this->token, $this->uploadedVideo($fixture, 'video/mp4'), ['isPublic' => 'true']);
    $collection = $this->createCollection($this->token);
    $this->added($this->token, $collection, $id);
    $this->added($this->token, 'explore', $collection);
    $this->entityManager()->clear();
    $this->consume('feed');
    $this->publisher->messages = [];
    $this->entityManager()->clear();

    return $id;
  }

  private function tryNow(): void {
    $this->entityManager()->clear();
    $this->hasten('posters');
    $this->consume('posters');
    $this->entityManager()->clear();
  }

  private function poster(string $id): ?string {
    $poster = $this->connection()->fetchOne("SELECT json_extract(kind, '$.poster') FROM media WHERE uuid = ?", [$id]);

    if (!\is_string($poster)) {
      return null;
    }

    return $poster;
  }

  /**
   * @return array{topic: string, data: array{id: string, poster: string}, private: bool}
   */
  private static function told(string $id, string $poster): array {
    return ['topic' => 'posters/' . $id, 'data' => ['id' => $id, 'poster' => $poster], 'private' => true];
  }
}
