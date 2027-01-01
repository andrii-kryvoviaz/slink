<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Video\Infrastructure\MessageHandler;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Slink\Collection\Domain\Service\CollectionCoverGeneratorInterface;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Image\Domain\Service\ImageProcessorInterface;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Domain\ValueObject\Video;
use Slink\Shared\Application\Persistence\TransactionInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\FileSystem\Store\LocalStore;
use Slink\Video\Domain\Exception\UnextractablePosterException;
use Slink\Video\Domain\Service\FrameExtractorInterface;
use Slink\Video\Infrastructure\Ffmpeg\Ffmpeg;
use Slink\Video\Infrastructure\Ffmpeg\FrameExtractor;
use Slink\Video\Infrastructure\Message\PosterRequested;
use Slink\Video\Infrastructure\MessageHandler\PosterRequestedHandler;
use Slink\Video\Infrastructure\Service\PosterGenerator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\UnrecoverableExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Tests\Support\Sample;
use Tests\Support\WiresVipsProcessor;

#[Group('sc-2348')]
final class PosterRequestedHandlerTest extends TestCase {
  use WiresVipsProcessor;

  private const string ID = '7b1f6f6e-3a52-4d6e-9d57-0f2f0c1b6a11';
  private const string ORIGINAL = self::ID . '.mp4';
  private const string POSTER = self::ID . '.webp';

  private string $folder;
  private LocalStore $files;

  /** @var list<string> */
  private array $workspaces = [];

  protected function setUp(): void {
    $this->folder = \sys_get_temp_dir() . '/slink_poster_' . \bin2hex(\random_bytes(8));
    $this->files = new LocalStore($this->folder . '/files');
    $this->files->write(Key::parse(self::ORIGINAL), 'original');
  }

  protected function tearDown(): void {
    new Filesystem()->remove($this->folder);
  }

  #[Test]
  public function itStoresThePosterAndRemovesItsTemporaryFiles(): void {
    $media = $this->media(poster: Poster::Pending);

    $this->handle($media, static function (File $file): bool {
      self::assertStringEqualsFile($file->getPathname(), 'original');

      return true;
    }, $this->remote());

    self::assertSame('encoded', $this->files->read(Key::parse(self::POSTER)));
    self::assertEquals(new Video(new Dimensions(320, 180), 1.5, poster: Poster::Ready), $media->getMetadata()->getKind());
    $this->assertNoWorkspaceIsLeft();
  }

  #[Test]
  #[TestWith([false])]
  #[TestWith([true])]
  public function itFailsWithoutAPosterAndRemovesItsTemporaryFiles(bool $passing): void {
    $media = $this->media(poster: Poster::Pending);

    $failure = $this->failure($media, static function () use ($passing): bool {
      if ($passing) {
        throw new UnextractablePosterException();
      }

      return false;
    }, $this->remote());

    self::assertSame($passing, !$failure instanceof UnrecoverableExceptionInterface);
    self::assertFalse($this->files->has(Key::parse(self::POSTER)));
    self::assertEquals(new Video(new Dimensions(320, 180), 1.5, poster: Poster::Pending), $media->getMetadata()->getKind());
    $this->assertNoWorkspaceIsLeft();
  }

  #[Test]
  public function itReadsALocalOriginalInPlaceAndKeepsIt(): void {
    $this->handle($this->media(poster: Poster::Pending), static fn (): bool => true);

    self::assertSame([$this->folder . '/files'], $this->workspaces);
    self::assertSame('original', $this->files->read(Key::parse(self::ORIGINAL)));
    self::assertSame('encoded', $this->files->read(Key::parse(self::POSTER)));
  }

  #[Test]
  #[TestWith([false])]
  #[TestWith([true])]
  public function itTriesAgainOnlyWhenALocalOriginalIsGone(bool $gone): void {
    $failure = $this->failure($this->media(poster: Poster::Pending), static function (File $file) use ($gone): bool {
      if ($gone) {
        \exec('rm -f ' . \escapeshellarg($file->getPathname()));
      }

      return false;
    });

    self::assertSame($gone, !$failure instanceof UnrecoverableExceptionInterface);
    self::assertSame(!$gone, $this->files->has(Key::parse(self::ORIGINAL)));
  }

  #[Test]
  public function itTriesAgainWhenTheOriginalWasNotReadInFull(): void {
    $stream = FileStream::fromString('orig');
    $store = $this->createStub(StoreInterface::class);
    $store->method('stream')->willReturn(new FileStream($stream->resource(), \strlen('original')));

    $failure = $this->failure($this->media(poster: Poster::Pending), static fn (): bool => false, $store);

    self::assertNotInstanceOf(UnrecoverableExceptionInterface::class, $failure);
    self::assertSame([], $this->workspaces);
  }

  #[Test]
  public function itChangesNothingForAVideoThatHasItsPoster(): void {
    $this->files->write(Key::parse(self::POSTER), 'ready');

    $this->handle($this->media(poster: Poster::Ready), static fn (): bool => true);

    self::assertSame('ready', $this->files->read(Key::parse(self::POSTER)));
    self::assertSame([], $this->workspaces);
  }

  #[Test]
  public function itChangesNothingForAMissingMedium(): void {
    $this->handle(null, static fn (): bool => true);

    self::assertFalse($this->files->has(Key::parse(self::POSTER)));
    self::assertSame([], $this->workspaces);
  }

  #[Test]
  public function itMakesAPosterWithoutHoldingTheFrameInMemory(): void {
    $this->sample('noisy.mp4');
    $frames = new FrameExtractor(new Ffmpeg());
    $size = 0;
    \memory_reset_peak_usage();
    $before = \memory_get_usage();

    $this->handle($this->media(poster: Poster::Pending), static function (File $file, string $target) use ($frames, &$size): bool {
      $drawn = $frames->extract($file, $target);
      $size = (int) \filesize($target);

      return $drawn;
    }, images: $this->createVipsProcessor());

    self::assertGreaterThan(40 * 1024 ** 2, $size);
    self::assertLessThan($size, \memory_get_peak_usage() - $before);
    self::assertSame([320, 180], \array_slice(\getimagesizefromstring((string) $this->files->read(Key::parse(self::POSTER))) ?: [], 0, 2));
  }

  #[Test]
  public function itGivesUpAtOnceOnAVideoLargerThanEightK(): void {
    $this->sample('giant.mp4');

    $failure = $this->failure($this->media(poster: Poster::Pending), new FrameExtractor(new Ffmpeg())->extract(...));

    self::assertInstanceOf(UnrecoverableExceptionInterface::class, $failure);
    self::assertFalse($this->files->has(Key::parse(self::POSTER)));
  }

  private function sample(string $fixture): void {
    new Filesystem()->copy(Sample::path($fixture), $this->folder . '/files/' . self::ORIGINAL, true);
  }

  private function remote(): StoreInterface {
    $store = $this->createStub(StoreInterface::class);
    $store->method('stream')->willReturn(FileStream::fromString('original'));
    $store->method('write')->willReturnCallback($this->files->write(...));

    return $store;
  }

  private function media(Poster $poster): Media {
    return Media::create(
      ID::fromString(self::ID),
      null,
      MediaAttributes::create(self::ORIGINAL, ''),
      new MediaMetadata(8, 'video/mp4', new Video(new Dimensions(320, 180), 1.5, $poster), 'hash'),
    );
  }

  /**
   * @param \Closure(File, string, ?float): bool $frame
   */
  private function failure(Media $media, \Closure $frame, ?StoreInterface $files = null): \Throwable {
    try {
      $this->handle($media, $frame, $files);
    } catch (\Throwable $failure) {
      return $failure;
    }

    self::fail('The job ended without a failure.');
  }

  /**
   * @param \Closure(File, string, ?float): bool $frame
   */
  private function handle(?Media $media, \Closure $frame, ?StoreInterface $files = null, ?ImageProcessorInterface $images = null): void {
    $store = $this->createStub(MediaStoreRepositoryInterface::class);
    $store->method('get')->willReturnCallback(static fn (): Media => $media ?? throw new NotFoundException());
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('media')->willReturn($files ?? $this->files);
    $frames = $this->createStub(FrameExtractorInterface::class);
    $frames->method('extract')->willReturnCallback(function (File $file, string $target, ?float $moment = null) use ($frame): bool {
      $this->workspaces[] = $file->getPath();

      return $frame($file, $target, $moment);
    });
    $encoder = $this->createStub(ImageProcessorInterface::class);
    $encoder->method('process')->willReturn('encoded');

    $transaction = $this->createStub(TransactionInterface::class);
    $transaction->method('run')->willReturnCallback(static fn (callable $work): mixed => $work());

    $feed = $this->createStub(MessageBusInterface::class);
    $feed->method('dispatch')->willReturnCallback(static fn (object $queued): Envelope => new Envelope($queued));

    new PosterRequestedHandler(
      $store,
      $storage,
      new PosterGenerator($storage, $frames, $images ?? $encoder),
      $this->createStub(ContentRepositoryInterface::class),
      $this->createStub(CollectionCoverGeneratorInterface::class),
      $this->createStub(EventDispatcherInterface::class),
      $transaction,
      $feed,
    )(new PosterRequested(self::ID));
  }

  private function assertNoWorkspaceIsLeft(): void {
    self::assertNotSame([], $this->workspaces);

    foreach ($this->workspaces as $workspace) {
      self::assertDirectoryDoesNotExist($workspace);
    }
  }
}
