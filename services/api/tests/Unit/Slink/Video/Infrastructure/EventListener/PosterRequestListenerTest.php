<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Video\Infrastructure\EventListener;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\Kind;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Domain\ValueObject\Video;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Video\Infrastructure\EventListener\PosterRequestListener;
use Slink\Video\Infrastructure\Message\PosterRequested;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[Group('sc-2348')]
final class PosterRequestListenerTest extends TestCase {
  private const string ID = '7b1f6f6e-3a52-4d6e-9d57-0f2f0c1b6a11';

  /**
   * @return iterable<string, array{string, Kind, list<string>}>
   */
  public static function media(): iterable {
    yield 'a video without a poster' => ['clip.mp4', new Video(new Dimensions(320, 180), 1.5, poster: Poster::Pending), [self::ID]];
    yield 'a video with a poster' => ['clip.mp4', new Video(new Dimensions(320, 180), 1.5, poster: Poster::Ready), []];
    yield 'a video whose poster was given up' => ['clip.mp4', new Video(new Dimensions(320, 180), 1.5, poster: Poster::None), []];
    yield 'an image' => ['photo.png', new Image(new Dimensions(320, 180)), []];
  }

  /**
   * @param list<string> $expected
   */
  #[Test]
  #[DataProvider('media')]
  public function itQueuesOnlyAVideoThatWaitsForItsPoster(string $file, Kind $kind, array $expected): void {
    $queued = [];
    $bus = $this->createStub(MessageBusInterface::class);
    $bus->method('dispatch')->willReturnCallback(static function (object $message) use (&$queued): Envelope {
      self::assertInstanceOf(PosterRequested::class, $message);
      $queued[] = $message->id;

      return new Envelope($message);
    });

    new PosterRequestListener($bus)->postPersist(new MediaView(
      self::ID,
      new ResourceView(self::ID, $kind->type(), null, 0, DateTime::now()),
      MediaAttributes::create($file, ''),
      new MediaMetadata(512, 'application/octet-stream', $kind, 'hash'),
    ));

    self::assertSame($expected, $queued);
  }
}
