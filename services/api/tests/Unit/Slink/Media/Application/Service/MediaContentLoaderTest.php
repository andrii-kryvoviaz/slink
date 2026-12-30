<?php

declare(strict_types=1);

namespace Unit\Slink\Media\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\ImageContentTransformer;
use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Media\Domain\Service\MediaContentTransformerInterface;
use Slink\Image\Domain\Service\ImageRetrievalInterface;
use Slink\Image\Domain\Service\ImageSanitizerInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Image\Domain\ValueObject\ImageOptions;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Tests\Support\ReadsItems;

final class MediaContentLoaderTest extends TestCase {
  use ReadsItems;

  private ImageRetrievalInterface&Stub $imageRetrieval;
  private ImageSanitizerInterface&Stub $sanitizer;
  private StoreInterface&Stub $images;
  private StorageInterface&Stub $storage;

  public function setUp(): void {
    parent::setUp();

    $this->imageRetrieval = $this->createStub(ImageRetrievalInterface::class);
    $this->sanitizer = $this->createStub(ImageSanitizerInterface::class);

    $this->images = $this->createStub(StoreInterface::class);
    $this->storage = $this->createStub(StorageInterface::class);
    $this->storage->method('files')->willReturn($this->images);
  }

  private function imageView(string $fileName, string $mimeType, ResourceType $type = ResourceType::Image): MediaView&Stub {
    $imageView = $this->createStub(MediaView::class);
    $imageView->method('getFileName')->willReturn($fileName);
    $imageView->method('getMimeType')->willReturn($mimeType);
    $imageView->method('key')->willReturn(Key::parse($fileName));
    $imageView->method('type')->willReturn($type);

    return $imageView;
  }

  private function createLoader(
    ?ImageRetrievalInterface $imageRetrieval = null,
    ?ImageSanitizerInterface $sanitizer = null,
  ): MediaContentLoader {
    return new MediaContentLoader(
      new ServiceLocator([
        ResourceType::Image->value => fn (): ImageContentTransformer => new ImageContentTransformer(
          $imageRetrieval ?? $this->imageRetrieval,
          $sanitizer ?? $this->sanitizer,
        ),
      ]),
      $this->storage,
    );
  }

  #[Test]
  public function itReturnsTheStoredContentAndMimeType(): void {
    $this->images->method('stream')->willReturn(FileStream::fromString('binary-bytes'));

    $item = $this->createLoader()->load(
      $this->imageView('test-file.jpg', 'image/jpeg'),
      new Variant(),
      CachePolicy::revocable(),
    );

    $this->assertSame('binary-bytes', self::bodyOf($item));
    $this->assertSame('image/jpeg', $item->type);
  }

  #[Test]
  public function itThrowsNotFoundWhenTheStoredFileIsMissing(): void {
    $this->images->method('stream')->willThrowException(new NotFoundException());

    $this->expectException(NotFoundException::class);

    $this->createLoader()->load(
      $this->imageView('missing.jpg', 'image/jpeg'),
      new Variant(),
      CachePolicy::revocable(),
    );
  }

  #[Test]
  public function itCarriesTheCachePolicyForOriginalsAndTransforms(): void {
    $this->images->method('stream')->willReturn(FileStream::fromString('original'));
    $this->imageRetrieval->method('getImage')->willReturn('transformed');
    $policy = CachePolicy::privateImmutable();

    foreach ([new Variant(), new Variant(parameters: ['width' => 200])] as $variant) {
      $item = $this->createLoader()->load($this->imageView('img.png', 'image/png'), $variant, $policy);

      $this->assertSame($policy, $item->cachePolicy);
    }
  }

  #[Test]
  public function itThrowsNotFoundWhenNothingCanBeTransformed(): void {
    $this->imageRetrieval->method('getImage')->willReturn(null);

    $this->expectException(NotFoundException::class);

    $this->createLoader()->load(
      $this->imageView('missing.jpg', 'image/jpeg'),
      new Variant(parameters: ['width' => 200]),
      CachePolicy::revocable(),
    );
  }

  #[Test]
  public function itServesTheOriginalWhenNoTransformerSupportsTheType(): void {
    $this->images->method('stream')->willReturn(FileStream::fromString('clip-bytes'));
    $this->imageRetrieval->method('getImage')->willReturn('transformed');

    $item = $this->createLoader()->load(
      $this->imageView('clip.mp4', 'video/mp4', ResourceType::Video),
      new Variant('webp', ['width' => 200]),
      CachePolicy::revocable(),
    );

    $this->assertSame('clip-bytes', self::bodyOf($item));
    $this->assertSame('video/mp4', $item->type);
  }

  #[Test]
  public function aTypeWithoutATransformerKnowsNoParameters(): void {
    $loader = $this->createLoader();
    $query = ['width' => 'abc'];

    $this->assertEquals(new Variant('mp4'), $loader->read($this->imageView('clip.mp4', 'video/mp4', ResourceType::Video), 'mp4', $query));
    $this->assertEquals(new Variant('mp4'), $loader->variant(VideoFormat::MP4, 'mp4', $query));
  }

  #[Test]
  public function aTypeReadsItsOwnParameters(): void {
    $loader = $this->createLoader();
    $query = ['width' => '30', 'bitrate' => '128', 's' => 'sig'];

    $this->assertEquals(new Variant('mp3', ['width' => 30]), $loader->read($this->imageView('img.png', 'image/png'), 'mp3', $query));
    $this->assertEquals(new Variant('webp', ['width' => 30]), $loader->variant(ImageFormat::PNG, 'webp', $query));
  }

  #[Test]
  public function itServesTheOriginalWhenTheTransformerLeavesASizedRequestToIt(): void {
    $this->images->method('stream')->willReturn(FileStream::fromString('clip-bytes'));

    $loader = new MediaContentLoader(
      new ServiceLocator([
        ResourceType::Video->value => fn (): MediaContentTransformerInterface => $this->createStub(MediaContentTransformerInterface::class),
      ]),
      $this->storage,
    );

    $item = $loader->load(
      $this->imageView('clip.mp4', 'video/mp4', ResourceType::Video),
      new Variant(parameters: ['width' => 1920]),
      CachePolicy::revocable(),
    );

    $this->assertSame('clip-bytes', self::bodyOf($item));
    $this->assertSame('video/mp4', $item->type);
  }

  #[Test]
  public function itAppliesTransformsAsProvided(): void {
    $captured = null;
    $imageRetrieval = $this->createStub(ImageRetrievalInterface::class);
    $imageRetrieval
      ->method('getImage')
      ->willReturnCallback(function (ImageOptions $options) use (&$captured): string {
        $captured = $options->toPayload();
        return 'bytes';
      });

    $loader = $this->createLoader(imageRetrieval: $imageRetrieval);

    $loader->load(
      $this->imageView('img.jpg', 'image/jpeg'),
      new Variant(parameters: ['width' => 200, 'height' => 100]),
      CachePolicy::revocable(),
    );

    $this->assertIsArray($captured);
    $this->assertSame(200, $captured['width']);
    $this->assertSame(100, $captured['height']);
  }

  #[Test]
  public function itTriggersFormatConversionWhenRequestedDiffersFromOriginal(): void {
    $this->imageRetrieval->method('getImage')->willReturn('converted');

    $item = $this->createLoader()->load(
      $this->imageView('img.png', 'image/png'),
      new Variant('webp'),
      CachePolicy::revocable(),
    );

    $this->assertSame('image/webp', $item->type);
    $this->assertSame('converted', self::bodyOf($item));
  }

  #[Test]
  public function itDoesNotTriggerFormatConversionWhenRequestedMatchesOriginal(): void {
    $this->images->method('stream')->willReturn(FileStream::fromString('original'));

    $item = $this->createLoader()->load(
      $this->imageView('img.gif', 'image/gif'),
      new Variant('gif'),
      CachePolicy::revocable(),
    );

    $this->assertSame('image/gif', $item->type);
  }

  #[Test]
  public function itHandlesJpegJpgAliasesWithoutConversion(): void {
    $this->images->method('stream')->willReturn(FileStream::fromString('jpeg-bytes'));

    $item = $this->createLoader()->load(
      $this->imageView('img.jpeg', 'image/jpeg'),
      new Variant('jpg'),
      CachePolicy::revocable(),
    );

    $this->assertSame('image/jpeg', $item->type);
  }

  #[Test]
  public function itSanitizesContentForSensitiveMimeTypes(): void {
    $sanitizer = $this->createStub(ImageSanitizerInterface::class);
    $sanitizer->method('sanitize')->willReturnCallback(static fn (string $content): string => "clean:{$content}");

    $imageRetrieval = $this->createStub(ImageRetrievalInterface::class);
    $imageRetrieval->method('getImage')->willReturn('<svg><script>x</script></svg>');

    $loader = $this->createLoader(imageRetrieval: $imageRetrieval, sanitizer: $sanitizer);

    $item = $loader->load(
      $this->imageView('img.svg', 'image/svg+xml'),
      new Variant(),
      CachePolicy::revocable(),
    );

    $this->assertSame('clean:<svg><script>x</script></svg>', self::bodyOf($item));
  }

  #[Test]
  public function itNeverServesTheOriginalOfAFileThatNeedsSanitizing(): void {
    $sanitizer = $this->createStub(ImageSanitizerInterface::class);
    $this->images->method('stream')->willReturn(FileStream::fromString('<svg><script>x</script></svg>'));
    $this->imageRetrieval->method('getImage')->willReturn(null);

    $this->expectException(NotFoundException::class);

    $this->createLoader(sanitizer: $sanitizer)->load(
      $this->imageView('img.svg', 'image/svg+xml'),
      new Variant(),
      CachePolicy::revocable(),
    );
  }

  #[Test]
  public function itSkipsTransformParamsWhenTheFormatCannotBeResized(): void {
    $captured = null;
    $imageRetrieval = $this->createStub(ImageRetrievalInterface::class);
    $imageRetrieval
      ->method('getImage')
      ->willReturnCallback(function (ImageOptions $options) use (&$captured): string {
        $captured = $options->toPayload();
        return 'bytes';
      });

    $loader = $this->createLoader($imageRetrieval);

    $loader->load(
      $this->imageView('img.svg', 'image/svg+xml'),
      new Variant(parameters: ['width' => 200, 'height' => 100]),
      CachePolicy::revocable(),
    );

    $this->assertIsArray($captured);
    $this->assertNull($captured['width']);
    $this->assertNull($captured['height']);
  }

  #[Test]
  public function itServesTheOriginalOfAnUnknownFormat(): void {
    $this->images->method('stream')->willReturn(FileStream::fromString('unknown-bytes'));

    $item = $this->createLoader()->load(
      $this->imageView('img.jxl', 'image/jxl'),
      new Variant('webp'),
      CachePolicy::revocable(),
    );

    $this->assertSame('unknown-bytes', self::bodyOf($item));
    $this->assertSame('image/jxl', $item->type);
  }

  #[Test]
  #[TestWith(['ico', 'image/x-icon'])]
  #[TestWith(['tga', 'image/x-tga'])]
  #[TestWith(['heic', 'image/heic'])]
  #[TestWith(['tiff', 'image/tiff'])]
  public function itServesTheOriginalOfAFormatThatCannotBeWritten(string $extension, string $mimeType): void {
    $this->images->method('stream')->willReturn(FileStream::fromString('original-bytes'));
    $this->imageRetrieval->method('getImage')->willReturn('converted');

    $item = $this->createLoader()->load(
      $this->imageView('img.' . $extension, $mimeType),
      new Variant('jpg'),
      CachePolicy::revocable(),
    );

    $this->assertSame('original-bytes', self::bodyOf($item));
    $this->assertSame($mimeType, $item->type);
  }
}
