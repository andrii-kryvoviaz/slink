<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Service\Upload\Stage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Service\Upload\Stage\DescribeUploadStage;
use Slink\Media\Domain\Exception\UndeterminableExtensionException;
use Slink\Media\Domain\Format\Convertible;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Service\MediaAnalyzerInterface;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\FileSystem\Checksum;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Support\ImageFormatFixtures;
use Tests\Unit\Slink\Media\Application\Service\Upload\UploadContextFactoryTrait;

class DescribeUploadStageTest extends TestCase {
  use ImageFormatFixtures;
  use UploadContextFactoryTrait;

  /**
   * @throws Exception
   */
  #[Test]
  public function itDerivesFileNameFromIdAndExtensionAndBuildsMetadata(): void {
    $analyzer = $this->createMock(MediaAnalyzerInterface::class);

    $stage = new DescribeUploadStage($this->analyzers($analyzer));

    $file = $this->createStub(File::class);
    $file->method('guessExtension')->willReturn('webp');
    $file->method('getMimeType')->willReturn('image/webp');
    $file->method('getPathname')->willReturn('/tmp/test.webp');
    $file->method('getSize')->willReturn(512);

    $checksum = Checksum::ofContent('tagged');
    $image = new Image(new Dimensions(800, 600));
    $analyzer->expects($this->once())
      ->method('analyze')
      ->with($file, ImageFormat::WebP)
      ->willReturn($image);

    $id = ID::generate();
    $context = $this->uploadContext($file, id: $id, format: ImageFormat::WebP)->withChecksum($checksum);

    $result = $stage->process($context);

    $this->assertSame(sprintf('%s.webp', $id->toString()), $result->key()->toString());
    $this->assertEquals(new MediaMetadata(512, 'image/webp', $image, $checksum->toString()), $result->metadata());
  }

  /**
   * @return iterable<string, array{ImageFormat}>
   */
  public static function kept(): iterable {
    foreach (ImageFormat::cases() as $format) {
      if (!$format->is(Convertible::class)) {
        yield $format->label() => [$format];
      }
    }
  }

  /**
   * @throws Exception
   */
  #[Test]
  #[DataProvider('kept')]
  public function itNamesEveryImageAfterTheTypeFoundInTheFile(ImageFormat $format): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'describe');
    $this->registerTempFile($path);
    file_put_contents($path, $this->imageBytes($format->value));
    $file = new File($path);

    $analyzer = $this->createStub(MediaAnalyzerInterface::class);
    $analyzer->method('analyze')->willReturn(new Image(new Dimensions(32, 32)));

    $result = new DescribeUploadStage($this->analyzers($analyzer))->process($this->uploadContext($file, format: $format));

    $this->assertSame($file->guessExtension(), $result->key()->extension());
    $this->assertSame($file->getMimeType(), $result->metadata()->getMimeType());
  }

  /**
   * @return ServiceLocator<MediaAnalyzerInterface>
   */
  private function analyzers(MediaAnalyzerInterface $analyzer): ServiceLocator {
    return new ServiceLocator([ImageFormat::class => static fn (): MediaAnalyzerInterface => $analyzer]);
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
    $file->method('getMimeType')->willReturn('image/jpeg');
    $file->method('getPathname')->willReturn($path);
    $file->method('getSize')->willReturn(512);

    $image = new Image(new Dimensions(800, 600));
    $analyzer = $this->createMock(MediaAnalyzerInterface::class);
    $analyzer->expects($this->once())
      ->method('analyze')
      ->with($file, ImageFormat::JPEG)
      ->willReturn($image);

    try {
      $result = (new DescribeUploadStage($this->analyzers($analyzer)))->process($this->uploadContext($file));

      $this->assertEquals(new MediaMetadata(512, 'image/jpeg', $image, Checksum::ofContent('current')->toString()), $result->metadata());
    } finally {
      unlink($path);
    }
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itThrowsWhenExtensionCannotBeDetermined(): void {
    $analyzer = $this->createMock(MediaAnalyzerInterface::class);

    $stage = new DescribeUploadStage($this->analyzers($analyzer));

    $file = $this->createStub(File::class);
    $file->method('guessExtension')->willReturn(null);

    $analyzer->expects($this->never())->method('analyze');

    $context = $this->uploadContext($file);

    $this->expectException(UndeterminableExtensionException::class);

    $stage->process($context);
  }
}
