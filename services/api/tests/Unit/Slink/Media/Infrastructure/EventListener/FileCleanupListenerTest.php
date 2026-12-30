<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Infrastructure\EventListener;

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
use Slink\Media\Infrastructure\EventListener\FileCleanupListener;
use Slink\Media\Infrastructure\Message\FileOrphaned;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[Group('sc-1023')]
final class FileCleanupListenerTest extends TestCase {
  /**
   * @return iterable<string, array{string, ?Kind, list<string>}>
   */
  public static function media(): iterable {
    yield 'a video' => ['clip.mp4', new Video(new Dimensions(320, 180), 1.5, Poster::Ready), ['clip.mp4', 'clip.webp']];
    yield 'an image' => ['photo.webp', new Image(new Dimensions(320, 180)), ['photo.webp']];
    yield 'a file without metadata' => ['photo.png', null, ['photo.png']];
  }

  /**
   * @param list<string> $expected
   */
  #[Test]
  #[DataProvider('media')]
  public function itQueuesEveryFileOfAMediumOnce(string $file, ?Kind $kind, array $expected): void {
    $queued = [];
    $bus = $this->createStub(MessageBusInterface::class);
    $bus->method('dispatch')->willReturnCallback(static function (object $message) use (&$queued): Envelope {
      self::assertInstanceOf(FileOrphaned::class, $message);
      $queued[] = $message->key;

      return new Envelope($message);
    });
    $id = '7b1f6f6e-3a52-4d6e-9d57-0f2f0c1b6a11';
    $metadata = null;
    $type = ResourceType::Image;

    if ($kind !== null) {
      $metadata = new MediaMetadata(512, 'application/octet-stream', $kind, 'hash');
      $type = $kind->type();
    }

    new FileCleanupListener($bus)->postRemove(new MediaView(
      $id,
      new ResourceView($id, $type, null, 0, DateTime::now()),
      MediaAttributes::create($file, ''),
      $metadata,
    ));

    self::assertSame($expected, $queued);
  }
}
