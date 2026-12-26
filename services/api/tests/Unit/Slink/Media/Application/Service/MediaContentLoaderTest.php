<?php

declare(strict_types=1);

namespace Unit\Slink\Media\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\ImageContentTransformer;
use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Media\Domain\Service\MediaContentTransformerInterface;
use Slink\Image\Domain\Service\ImageAnalyzerInterface;
use Slink\Image\Domain\Service\ImageRetrievalInterface;
use Slink\Image\Domain\Service\ImageSanitizerInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Image\Domain\ValueObject\ImageOptions;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class MediaContentLoaderTest extends TestCase {
  private ImageAnalyzerInterface&Stub $imageAnalyzer;
  private ImageRetrievalInterface&Stub $imageRetrieval;
  private ImageSanitizerInterface&Stub $sanitizer;
  private StoreInterface&Stub $images;
  private StorageInterface&Stub $storage;

  public function setUp(): void {
    parent::setUp();

    $this->imageAnalyzer = $this->createStub(ImageAnalyzerInterface::class);
    $this->imageRetrieval = $this->createStub(ImageRetrievalInterface::class);
    $this->sanitizer = $this->createStub(ImageSanitizerInterface::class);

    $this->images = $this->createStub(StoreInterface::class);
    $this->storage = $this->createStub(StorageInterface::class);
    $this->storage->method('images')->willReturn($this->images);

    $this->imageAnalyzer->method('supportsResize')->willReturn(true);
    $this->sanitizer->method('requiresSanitization')->willReturn(false);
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
    ?ImageAnalyzerInterface $imageAnalyzer = null,
    ?ImageRetrievalInterface $imageRetrieval = null,
    ?ImageSanitizerInterface $sanitizer = null,
  ): MediaContentLoader {
    return new MediaContentLoader(
      new ServiceLocator([
        ResourceType::Image->value => fn (): ImageContentTransformer => new ImageContentTransformer(
          $imageAnalyzer ?? $this->imageAnalyzer,
          $imageRetrieval ?? $this->imageRetrieval,
          $sanitizer ?? $this->sanitizer,
        ),
      ]),
      $this->storage,
    );
  }

  #[Test]
  public function itReturnsTheStoredContentAndMimeType(): void {
    $this->images->method('read')->willReturn('binary-bytes');

    $payload = $this->createLoader()->load(
      $this->imageView('test-file.jpg', 'image/jpeg'),
    );

    $this->assertSame('binary-bytes', $payload->content);
    $this->assertSame('image/jpeg', $payload->mimeType);
  }

  #[Test]
  public function itThrowsNotFoundWhenTheStoredFileIsMissing(): void {
    $this->images->method('read')->willReturn(null);

    $this->expectException(NotFoundException::class);

    $this->createLoader()->load(
      $this->imageView('missing.jpg', 'image/jpeg'),
    );
  }

  #[Test]
  public function itThrowsNotFoundWhenNothingCanBeTransformed(): void {
    $this->imageRetrieval->method('getImage')->willReturn(null);

    $this->expectException(NotFoundException::class);

    $this->createLoader()->load(
      $this->imageView('missing.jpg', 'image/jpeg'),
      transforms: ['width' => 200],
    );
  }

  #[Test]
  public function itServesTheOriginalWhenNoTransformerSupportsTheType(): void {
    $this->images->method('read')->willReturn('clip-bytes');
    $this->imageRetrieval->method('getImage')->willReturn('transformed');

    $payload = $this->createLoader()->load(
      $this->imageView('clip.mp4', 'video/mp4', ResourceType::Video),
      'webp',
      ['width' => 200],
    );

    $this->assertSame('clip-bytes', $payload->content);
    $this->assertSame('video/mp4', $payload->mimeType);
  }

  #[Test]
  public function itServesTheOriginalWhenTheTransformerLeavesASizedRequestToIt(): void {
    $this->images->method('read')->willReturn('clip-bytes');

    $loader = new MediaContentLoader(
      new ServiceLocator([
        ResourceType::Video->value => fn (): MediaContentTransformerInterface => $this->createStub(MediaContentTransformerInterface::class),
      ]),
      $this->storage,
    );

    $payload = $loader->load(
      $this->imageView('clip.mp4', 'video/mp4', ResourceType::Video),
      transforms: ['width' => 1920],
    );

    $this->assertSame('clip-bytes', $payload->content);
    $this->assertSame('video/mp4', $payload->mimeType);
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
      transforms: ['width' => 200, 'height' => 100, 'quality' => 80, 'crop' => false, 'filter' => null],
    );

    $this->assertIsArray($captured);
    $this->assertSame(200, $captured['width']);
    $this->assertSame(100, $captured['height']);
    $this->assertSame(80, $captured['quality']);
  }

  #[Test]
  public function itTriggersFormatConversionWhenRequestedDiffersFromOriginal(): void {
    $this->imageRetrieval->method('getImage')->willReturn('converted');

    $payload = $this->createLoader()->load(
      $this->imageView('img.png', 'image/png'),
      'webp',
    );

    $this->assertSame('image/webp', $payload->mimeType);
    $this->assertSame('converted', $payload->content);
  }

  #[Test]
  public function itDoesNotTriggerFormatConversionWhenRequestedMatchesOriginal(): void {
    $this->images->method('read')->willReturn('original');

    $payload = $this->createLoader()->load(
      $this->imageView('img.gif', 'image/gif'),
      'gif',
    );

    $this->assertSame('image/gif', $payload->mimeType);
  }

  #[Test]
  public function itHandlesJpegJpgAliasesWithoutConversion(): void {
    $this->images->method('read')->willReturn('jpeg-bytes');

    $payload = $this->createLoader()->load(
      $this->imageView('img.jpeg', 'image/jpeg'),
      'jpg',
    );

    $this->assertSame('image/jpeg', $payload->mimeType);
  }

  #[Test]
  public function itSanitizesContentForSensitiveMimeTypes(): void {
    $sanitizer = $this->createStub(ImageSanitizerInterface::class);
    $sanitizer->method('requiresSanitization')->willReturn(true);
    $sanitizer->method('sanitize')->willReturnCallback(static fn (string $content): string => "clean:{$content}");

    $imageRetrieval = $this->createStub(ImageRetrievalInterface::class);
    $imageRetrieval->method('getImage')->willReturn('<svg><script>x</script></svg>');

    $loader = $this->createLoader(imageRetrieval: $imageRetrieval, sanitizer: $sanitizer);

    $payload = $loader->load(
      $this->imageView('img.svg', 'image/svg+xml'),
    );

    $this->assertSame('clean:<svg><script>x</script></svg>', $payload->content);
  }

  #[Test]
  public function itNeverServesTheOriginalOfAFileThatNeedsSanitizing(): void {
    $sanitizer = $this->createStub(ImageSanitizerInterface::class);
    $sanitizer->method('requiresSanitization')->willReturn(true);
    $this->images->method('read')->willReturn('<svg><script>x</script></svg>');
    $this->imageRetrieval->method('getImage')->willReturn(null);

    $this->expectException(NotFoundException::class);

    $this->createLoader(sanitizer: $sanitizer)->load($this->imageView('img.svg', 'image/svg+xml'));
  }

  #[Test]
  public function itSkipsTransformParamsWhenAnalyzerDoesNotSupportResize(): void {
    $analyzer = $this->createStub(ImageAnalyzerInterface::class);
    $analyzer->method('supportsResize')->willReturn(false);

    $captured = null;
    $imageRetrieval = $this->createStub(ImageRetrievalInterface::class);
    $imageRetrieval
      ->method('getImage')
      ->willReturnCallback(function (ImageOptions $options) use (&$captured): string {
        $captured = $options->toPayload();
        return 'bytes';
      });

    $loader = $this->createLoader($analyzer, $imageRetrieval);

    $loader->load(
      $this->imageView('img.svg', 'image/svg+xml'),
      transforms: ['width' => 200, 'height' => 100, 'quality' => null, 'crop' => false, 'filter' => null],
    );

    $this->assertIsArray($captured);
    $this->assertNull($captured['width']);
    $this->assertNull($captured['height']);
  }
}
