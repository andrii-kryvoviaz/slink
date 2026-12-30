<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Video\Application\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Service\ImageRetrievalInterface;
use Slink\Image\Domain\ValueObject\ImageOptions;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Media\Domain\ValueObject\MediaContent;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Domain\Enum\ViewCount;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Video\Application\Service\VideoContentTransformer;

#[Group('sc-1026')]
final class VideoContentTransformerTest extends TestCase {
  private const string POSTER = 'clip.webp';

  /**
   * @return iterable<string, array{Variant, string, array<string, mixed>}>
   */
  public static function pictures(): iterable {
    yield 'webp' => [new Variant('webp'), 'image/webp', []];
    yield 'jpg' => [new Variant('jpg'), 'image/jpeg', ['format' => 'jpeg']];
    yield 'jpeg' => [new Variant('jpeg'), 'image/jpeg', ['format' => 'jpeg']];
    yield 'png' => [new Variant('png'), 'image/png', ['format' => 'png']];
    yield 'upper case webp' => [new Variant('WEBP'), 'image/webp', []];
    yield 'upper case jpg' => [new Variant('JPG'), 'image/jpeg', ['format' => 'jpeg']];
    yield 'every param' => [
      new Variant('webp', ['width' => 300, 'height' => 200, 'crop' => true, 'filter' => 'noir']),
      'image/webp',
      ['width' => 300, 'height' => 200, 'crop' => true, 'filter' => 'noir'],
    ];
  }

  /**
   * @param array<string, mixed> $options
   */
  #[Test]
  #[DataProvider('pictures')]
  public function anImageExtensionAsksForThePoster(Variant $variant, string $mimeType, array $options): void {
    $asked = null;
    $retrieval = $this->createStub(ImageRetrievalInterface::class);
    $retrieval->method('getImage')->willReturnCallback(static function (ImageOptions $options) use (&$asked): string {
      $asked = $options->toPayload();

      return 'poster';
    });

    $content = $this->transformer($retrieval)->transform($this->clip(), $variant);

    self::assertEquals(new MediaContent('poster', $mimeType, ViewCount::Skipped), $content);
    self::assertIsArray($asked);
    self::assertEquals(
      ['fileName' => self::POSTER, 'mimeType' => 'image/webp', ...$options],
      \array_filter($asked, static fn (mixed $value): bool => $value !== null),
    );
  }

  /**
   * @return iterable<string, array{Variant}>
   */
  public static function originals(): iterable {
    yield 'none' => [new Variant()];
    yield 'none with params' => [new Variant(parameters: ['width' => 1920])];
    yield 'stored' => [new Variant('mp4')];
    yield 'stored in upper case' => [new Variant('MP4')];
    yield 'stored with params' => [new Variant('mp4', ['width' => 300, 'height' => 300, 'crop' => true, 'filter' => 'noir'])];
    yield 'other video' => [new Variant('webm')];
    yield 'unknown' => [new Variant('foo')];
  }

  #[Test]
  #[DataProvider('originals')]
  public function anyOtherExtensionLeavesTheOriginal(Variant $variant): void {
    self::assertNull($this->transformer($this->retrieval('poster'))->transform($this->clip(), $variant));
  }

  #[Test]
  public function aMissingPosterIsNotFound(): void {
    $this->expectException(NotFoundException::class);

    $this->transformer($this->retrieval('poster'), false)->transform($this->clip(), new Variant('webp'));
  }

  #[Test]
  public function aPosterThatCannotBeReadIsNotFound(): void {
    $this->expectException(NotFoundException::class);

    $this->transformer($this->retrieval(null))->transform($this->clip(), new Variant('webp'));
  }

  /**
   * @param array<string, string> $query
   * @param array<string, int|bool|string> $parameters
   */
  #[Test]
  #[TestWith([null, [], []])]
  #[TestWith(['', [], []])]
  #[TestWith(['original', ['crop' => '0'], []])]
  #[TestWith(['mp4', [], []])]
  #[TestWith(['JPG', ['width' => '300', 'crop' => 'on'], ['width' => 300, 'crop' => true]])]
  #[TestWith(['webp', ['filter' => 'noir'], ['filter' => 'noir']])]
  public function aClipIsSharedAsItselfOrAsItsPoster(?string $extension, array $query, array $parameters): void {
    self::assertEquals(
      new Variant($extension, $parameters),
      $this->transformer($this->retrieval(null))->variant(VideoFormat::MP4, $extension, $query),
    );
  }

  /**
   * @param array<string, string> $query
   */
  #[Test]
  #[TestWith(['webm', [], 'format'])]
  #[TestWith(['mp3', [], 'format'])]
  #[TestWith(['svg', [], 'format'])]
  #[TestWith([null, ['width' => '200'], 'width'])]
  #[TestWith(['mp4', ['filter' => 'noir'], 'filter'])]
  #[TestWith(['webp', ['height' => '0'], 'height'])]
  public function aClipIsNeverSharedInAnotherWay(?string $extension, array $query, string $property): void {
    try {
      $this->transformer($this->retrieval(null))->variant(VideoFormat::MP4, $extension, $query);
      self::fail('The variant was accepted.');
    } catch (InvalidArgumentException $exception) {
      self::assertSame($property, $exception->getProperty());
    }
  }

  private function transformer(ImageRetrievalInterface $retrieval, bool $stored = true): VideoContentTransformer {
    $files = $this->createStub(StoreInterface::class);
    $files->method('has')->willReturnCallback(static fn (Key $key): bool => $stored && $key == Key::parse(self::POSTER));
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('files')->willReturn($files);

    return new VideoContentTransformer($retrieval, $storage);
  }

  private function retrieval(?string $content): ImageRetrievalInterface {
    $retrieval = $this->createStub(ImageRetrievalInterface::class);
    $retrieval->method('getImage')->willReturn($content);

    return $retrieval;
  }

  private function clip(): MediaView {
    $media = $this->createStub(MediaView::class);
    $media->method('getFileName')->willReturn('clip.mp4');
    $media->method('getMimeType')->willReturn('video/mp4');
    $media->method('previewFileName')->willReturn(self::POSTER);

    return $media;
  }
}
