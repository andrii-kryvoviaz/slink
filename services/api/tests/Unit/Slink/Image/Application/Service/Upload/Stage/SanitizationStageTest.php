<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service\Upload\Stage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\Upload\Stage\SanitizationStage;
use Slink\Image\Domain\Service\ImageSanitizerInterface;
use Slink\Media\Application\Service\Upload\UploadPipeline;
use Slink\Media\Domain\Format\ImageFormat;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Unit\Slink\Media\Application\Service\Upload\UploadContextFactoryTrait;

class SanitizationStageTest extends TestCase {
  use UploadContextFactoryTrait;

  /**
   * @throws Exception
   */
  #[Test]
  public function itReturnsContextUnchangedWhenSanitizationNotRequired(): void {
    $sanitizer = $this->createMock(ImageSanitizerInterface::class);

    $stage = new SanitizationStage($sanitizer);

    $file = $this->createStub(File::class);
    $file->method('getMimeType')->willReturn('image/jpeg');

    $sanitizer->expects($this->never())->method('sanitizeFile');

    $context = $this->contextWithFile($file);
    $result = new UploadPipeline([$stage])->run($context);

    $this->assertSame($file, $result->file());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itSanitizesFileWhenSanitizationRequired(): void {
    $sanitizer = $this->createMock(ImageSanitizerInterface::class);

    $stage = new SanitizationStage($sanitizer);

    $file = $this->createStub(File::class);
    $file->method('getMimeType')->willReturn('image/svg+xml');

    $sanitized = $this->createStub(File::class);

    $sanitizer->expects($this->once())
      ->method('sanitizeFile')
      ->with($file)
      ->willReturn($sanitized);

    $context = $this->contextWithFile($file, ImageFormat::SVG);
    $result = new UploadPipeline([$stage])->run($context);

    $this->assertSame($sanitized, $result->file());
  }
}
