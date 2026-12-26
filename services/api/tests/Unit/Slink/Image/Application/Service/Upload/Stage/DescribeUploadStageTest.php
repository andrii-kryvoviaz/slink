<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service\Upload\Stage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\Upload\Stage\DescribeUploadStage;
use Slink\Image\Domain\Exception\UndeterminableImageExtensionException;
use Slink\Image\Domain\Factory\ImageMetadataFactory;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\FileSystem\Checksum;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Unit\Slink\Image\Application\Service\Upload\UploadContextFactoryTrait;

class DescribeUploadStageTest extends TestCase {
  use UploadContextFactoryTrait;

  /**
   * @throws Exception
   */
  #[Test]
  public function itDerivesFileNameFromIdAndExtensionAndBuildsMetadata(): void {
    $metadataFactory = $this->createMock(ImageMetadataFactory::class);

    $stage = new DescribeUploadStage($metadataFactory);

    $file = $this->createStub(File::class);
    $file->method('guessExtension')->willReturn('webp');
    $file->method('getMimeType')->willReturn('image/webp');
    $file->method('getPathname')->willReturn('/tmp/test.webp');
    $file->method('getSize')->willReturn(512);

    $checksum = Checksum::ofContent('tagged');
    $metadata = new MediaMetadata(512, 'image/webp', new Image(800, 600), $checksum->toString());
    $metadataFactory->expects($this->once())
      ->method('createFromFile')
      ->with($file, $checksum)
      ->willReturn($metadata);

    $id = ID::generate();
    $context = $this->uploadContext($file, id: $id)->withChecksum($checksum);

    $result = $stage->process($context);

    $this->assertSame(sprintf('%s.webp', $id->toString()), $result->key()->toString());
    $this->assertSame($metadata, $result->metadata());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itTakesTheChecksumOfTheCurrentFileWhenNoStageDid(): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'describe');
    file_put_contents($path, 'current');

    $file = $this->createStub(File::class);
    $file->method('guessExtension')->willReturn('jpg');
    $file->method('getPathname')->willReturn($path);

    $metadata = new MediaMetadata(512, 'image/jpeg', new Image(800, 600));
    $metadataFactory = $this->createMock(ImageMetadataFactory::class);
    $metadataFactory->expects($this->once())
      ->method('createFromFile')
      ->with($file, Checksum::ofContent('current'))
      ->willReturn($metadata);

    try {
      $result = (new DescribeUploadStage($metadataFactory))->process($this->uploadContext($file));

      $this->assertSame($metadata, $result->metadata());
    } finally {
      unlink($path);
    }
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itThrowsWhenExtensionCannotBeDetermined(): void {
    $metadataFactory = $this->createMock(ImageMetadataFactory::class);

    $stage = new DescribeUploadStage($metadataFactory);

    $file = $this->createStub(File::class);
    $file->method('guessExtension')->willReturn(null);

    $metadataFactory->expects($this->never())->method('createFromFile');

    $context = $this->uploadContext($file);

    $this->expectException(UndeterminableImageExtensionException::class);

    $stage->process($context);
  }
}
