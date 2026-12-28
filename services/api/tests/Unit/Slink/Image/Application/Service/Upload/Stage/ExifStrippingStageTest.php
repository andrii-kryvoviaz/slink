<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service\Upload\Stage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\Upload\Stage\ExifStrippingStage;
use Slink\Image\Domain\Service\ImageFileTransformerInterface;
use Slink\Media\Application\Service\Upload\UploadPipeline;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Shared\Domain\FileSystem\Checksum;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Unit\Slink\Media\Application\Service\Upload\UploadContextFactoryTrait;

class ExifStrippingStageTest extends TestCase {
  use UploadContextFactoryTrait;

  /**
   * @throws Exception
   */
  #[Test]
  public function itStripsWhenContextResolvesToStripAndProfileSupported(): void {
    $checksum = Checksum::ofContent('image');
    $imageTransformer = $this->createMock(ImageFileTransformerInterface::class);

    $stage = new ExifStrippingStage($imageTransformer);

    $file = $this->createStub(File::class);
    $file->method('getMimeType')->willReturn('image/jpeg');
    $file->method('getPathname')->willReturn('/tmp/test.jpg');

    $imageTransformer->expects($this->once())
      ->method('stripExifMetadata')
      ->with('/tmp/test.jpg')
      ->willReturn($checksum);

    $context = $this->contextWithStripExifMetadata($file, true);

    $result = new UploadPipeline([$stage])->run($context);

    $this->assertSame($file, $result->file());
    $this->assertSame($checksum, $result->checksum());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itSkipsWhenContextResolvesToKeep(): void {
    $imageTransformer = $this->createMock(ImageFileTransformerInterface::class);

    $stage = new ExifStrippingStage($imageTransformer);

    $file = $this->createStub(File::class);
    $file->method('getMimeType')->willReturn('image/jpeg');
    $file->method('getPathname')->willReturn('/tmp/test.jpg');

    $imageTransformer->expects($this->never())->method('stripExifMetadata');

    $context = $this->contextWithStripExifMetadata($file, false);

    $result = new UploadPipeline([$stage])->run($context);

    $this->assertSame($file, $result->file());
    $this->assertNull($result->checksum());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itLeavesStrippingToTheConversionWhenOneIsRequired(): void {
    $imageTransformer = $this->createMock(ImageFileTransformerInterface::class);

    $stage = new ExifStrippingStage($imageTransformer);

    $file = $this->createStub(File::class);
    $file->method('getMimeType')->willReturn('image/heic');
    $file->method('getPathname')->willReturn('/tmp/test.heic');

    $imageTransformer->expects($this->never())->method('stripExifMetadata');

    $result = new UploadPipeline([$stage])->run($this->contextWithStripExifMetadata($file, true, ImageFormat::HEIC));

    $this->assertSame($file, $result->file());
    $this->assertNull($result->checksum());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itNeverStripsWhenProfileUnsupported(): void {
    $imageTransformer = $this->createMock(ImageFileTransformerInterface::class);

    $stage = new ExifStrippingStage($imageTransformer);

    $file = $this->createStub(File::class);
    $file->method('getMimeType')->willReturn('image/svg+xml');
    $file->method('getPathname')->willReturn('/tmp/test.svg');

    $imageTransformer->expects($this->never())->method('stripExifMetadata');

    $context = $this->contextWithStripExifMetadata($file, true, ImageFormat::SVG);

    $result = new UploadPipeline([$stage])->run($context);

    $this->assertSame($file, $result->file());
    $this->assertNull($result->checksum());
  }
}
