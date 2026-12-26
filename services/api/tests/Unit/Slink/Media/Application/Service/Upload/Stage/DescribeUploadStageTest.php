<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Service\Upload\Stage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Service\Upload\Stage\DescribeUploadStage;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Media\Domain\Exception\UndeterminableExtensionException;
use Slink\Media\Domain\Service\MediaAnalyzerInterface;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\FileSystem\Checksum;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Unit\Slink\Media\Application\Service\Upload\UploadContextFactoryTrait;

class DescribeUploadStageTest extends TestCase {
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
    $metadata = new MediaMetadata(512, 'image/webp', new Image(800, 600), $checksum->toString());
    $analyzer->expects($this->once())
      ->method('analyze')
      ->with($file, $checksum)
      ->willReturn($metadata);

    $id = ID::generate();
    $context = $this->uploadContext($file, id: $id)->withChecksum($checksum);

    $result = $stage->process($context);

    $this->assertSame(sprintf('%s.webp', $id->toString()), $result->key()->toString());
    $this->assertSame($metadata, $result->metadata());
  }

  /**
   * @return ServiceLocator<MediaAnalyzerInterface>
   */
  private function analyzers(MediaAnalyzerInterface $analyzer): ServiceLocator {
    return new ServiceLocator([ResourceType::Image->value => static fn (): MediaAnalyzerInterface => $analyzer]);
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
    $analyzer = $this->createMock(MediaAnalyzerInterface::class);
    $analyzer->expects($this->once())
      ->method('analyze')
      ->with($file, Checksum::ofContent('current'))
      ->willReturn($metadata);

    try {
      $result = (new DescribeUploadStage($this->analyzers($analyzer)))->process($this->uploadContext($file));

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
