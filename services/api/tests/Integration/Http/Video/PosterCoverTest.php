<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use PHPUnit\Framework\Attributes\Test;
use Slink\Collection\Domain\Service\CollectionCoverGeneratorInterface;
use Slink\Collection\Infrastructure\Service\CollectionCoverGenerator;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\DrivesQueues;
use Tests\Integration\Http\HttpTestCase;

final class PosterCoverTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesQueues;
  use PostsVideos;

  /** @var list<string> */
  private array $cleared = [];
  private int $failures = 1;

  protected function setUp(): void {
    parent::setUp();

    $covers = $this->createStub(CollectionCoverGeneratorInterface::class);
    $covers->method('invalidateCover')->willReturnCallback(function (string $collection): void {
      self::assertFalse($this->queues()->isTransactionActive(), 'The covers were cleared before the poster was committed.');

      if ($this->failures-- > 0) {
        throw new \RuntimeException('The storage is not reachable.');
      }

      $this->cleared[] = $collection;
    });
    static::getContainer()->set(CollectionCoverGenerator::class, $covers);
  }

  #[Test]
  public function aRetryClearsTheCoversThatCouldNotBeCleared(): void {
    $token = $this->actor('owner');
    $video = $this->storedVideo('clip.mp4', $token);
    $collection = $this->createCollection($token);
    $this->added($token, $collection, $video);

    $this->consume('posters');

    self::assertSame('ready', $this->connection()->fetchOne("SELECT json_extract(kind, '$.poster') FROM media WHERE uuid = ?", [$video]));
    self::assertSame([], $this->cleared);
    self::assertSame(1, $this->queued('posters'));

    $this->hasten('posters');
    $this->consume('posters');

    self::assertSame([$collection], $this->cleared);
    self::assertSame(0, $this->queued('posters'));
  }
}
