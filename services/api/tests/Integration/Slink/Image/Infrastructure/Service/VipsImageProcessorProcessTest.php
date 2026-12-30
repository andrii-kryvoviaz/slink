<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Image\Infrastructure\Service;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\ValueObject\Operation\Cover;
use Slink\Image\Domain\ValueObject\Operation\Fit;
use Slink\Image\Infrastructure\Service\VipsImageProcessor;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\FileStream;
use Tests\Support\WiresVipsProcessor;

final class VipsImageProcessorProcessTest extends TestCase {
  use WiresVipsProcessor;

  private VipsImageProcessor $processor;
  private string $workingDir;

  protected function setUp(): void {
    parent::setUp();

    $this->processor = $this->createVipsProcessor();
    $this->workingDir = \sys_get_temp_dir() . '/slink_process_' . \uniqid('', true);
    \mkdir($this->workingDir, 0777, true);
  }

  protected function tearDown(): void {
    foreach (\glob($this->workingDir . '/*') ?: [] as $file) {
      if (\is_file($file)) {
        \unlink($file);
      }
    }

    if (\is_dir($this->workingDir)) {
      \rmdir($this->workingDir);
    }

    parent::tearDown();
  }

  private function streamSource(string $path): FileSource {
    $resource = \fopen($path, 'rb');
    self::assertIsResource($resource);

    return FileSource::fromStream(new FileStream($resource, (int) \filesize($path)));
  }

  private function pathSource(string $path): FileSource {
    return FileSource::fromLocalPath($path);
  }

  private function decode(string $bytes): VipsImage {
    self::assertNotSame('', $bytes);

    return VipsImage::newFromBuffer($bytes);
  }

  #[Test]
  public function itFitsAStaticImagePreservingAspectRatio(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(800, 600, ['bands' => 3])->writeToFile($sourcePath);

    $bytes = $this->processor->process($this->streamSource($sourcePath), [new Fit(300, 300, false)], ImageFormat::PNG);

    $result = $this->decode($bytes);
    $this->assertSame(300, $result->width);
    $this->assertSame(225, $result->height);
  }

  #[Test]
  public function itFitsWithWidthOnlyPartialDimension(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(800, 600, ['bands' => 3])->writeToFile($sourcePath);

    $bytes = $this->processor->process($this->streamSource($sourcePath), [new Fit(400, null, false)], ImageFormat::PNG);

    $result = $this->decode($bytes);
    $this->assertSame(400, $result->width);
    $this->assertSame(300, $result->height);
  }

  #[Test]
  public function itFitsWithHeightOnlyPartialDimension(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(800, 600, ['bands' => 3])->writeToFile($sourcePath);

    $bytes = $this->processor->process($this->streamSource($sourcePath), [new Fit(null, 300, false)], ImageFormat::PNG);

    $result = $this->decode($bytes);
    $this->assertSame(400, $result->width);
    $this->assertSame(300, $result->height);
  }

  #[Test]
  public function itDoesNotUpscaleFitWhenUpscaleIsFalse(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(200, 150, ['bands' => 3])->writeToFile($sourcePath);

    $bytes = $this->processor->process($this->streamSource($sourcePath), [new Fit(800, 600, false)], ImageFormat::PNG);

    $result = $this->decode($bytes);
    $this->assertSame(200, $result->width);
    $this->assertSame(150, $result->height);
  }

  #[Test]
  public function itUpscalesFitWhenUpscaleIsTrue(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(200, 150, ['bands' => 3])->writeToFile($sourcePath);

    $bytes = $this->processor->process($this->streamSource($sourcePath), [new Fit(800, 600, true)], ImageFormat::PNG);

    $result = $this->decode($bytes);
    $this->assertSame(800, $result->width);
    $this->assertSame(600, $result->height);
  }

  #[Test]
  public function itCoversAndCenterCropsToTheBox(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(800, 600, ['bands' => 3])->writeToFile($sourcePath);

    $bytes = $this->processor->process($this->streamSource($sourcePath), [new Cover(new Dimensions(400, 400), false)], ImageFormat::PNG);

    $result = $this->decode($bytes);
    $this->assertSame(400, $result->width);
    $this->assertSame(400, $result->height);
  }

  #[Test]
  public function itDoesNotUpscaleCoverWhenUpscaleIsFalse(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(200, 150, ['bands' => 3])->writeToFile($sourcePath);

    $bytes = $this->processor->process($this->streamSource($sourcePath), [new Cover(new Dimensions(400, 400), false)], ImageFormat::PNG);

    $result = $this->decode($bytes);
    $this->assertSame(200, $result->width);
    $this->assertSame(150, $result->height);
  }

  #[Test]
  public function itUpscalesCoverWhenUpscaleIsTrue(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(200, 150, ['bands' => 3])->writeToFile($sourcePath);

    $bytes = $this->processor->process($this->streamSource($sourcePath), [new Cover(new Dimensions(400, 400), true)], ImageFormat::PNG);

    $result = $this->decode($bytes);
    $this->assertSame(400, $result->width);
    $this->assertSame(400, $result->height);
  }

  #[Test]
  public function itConvertsPngSourceToGifWithQualityWithoutQError(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(64, 48, ['bands' => 3])->writeToFile($sourcePath);

    $bytes = $this->processor->process($this->streamSource($sourcePath), [], ImageFormat::GIF, 80);

    $result = $this->decode($bytes);
    $this->assertSame('gifload_buffer', $result->get('vips-loader'));
  }

  #[Test]
  public function itConvertsToEachTargetFormatWithQuality(): void {
    $cases = [
      ['format' => ImageFormat::JPEG, 'loader' => 'jpegload_buffer'],
      ['format' => ImageFormat::PNG, 'loader' => 'pngload_buffer'],
      ['format' => ImageFormat::WebP, 'loader' => 'webpload_buffer'],
      ['format' => ImageFormat::AVIF, 'loader' => 'heifload_buffer'],
      ['format' => ImageFormat::GIF, 'loader' => 'gifload_buffer'],
    ];

    foreach ($cases as $case) {
      $sourcePath = $this->workingDir . '/source.png';

      VipsImage::black(64, 48, ['bands' => 3])->writeToFile($sourcePath);

      $bytes = $this->processor->process($this->streamSource($sourcePath), [], $case['format'], 70);

      $result = $this->decode($bytes);
      $this->assertSame($case['loader'], $result->get('vips-loader'), sprintf('Wrong saver for %s', $case['loader']));
    }
  }

  #[Test]
  public function itFitsPngWithQualitySetWithoutQError(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(800, 600, ['bands' => 3])->writeToFile($sourcePath);

    $bytes = $this->processor->process($this->streamSource($sourcePath), [new Fit(400, 300, false)], ImageFormat::PNG, 80);

    $result = $this->decode($bytes);
    $this->assertSame('pngload_buffer', $result->get('vips-loader'));
    $this->assertSame(400, $result->width);
    $this->assertSame(300, $result->height);
  }

  #[Test]
  public function itWritesTheGivenFormat(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(64, 48, ['bands' => 3])->writeToFile($sourcePath);

    $bytes = $this->processor->process($this->streamSource($sourcePath), [new Fit(32, 24, false)], ImageFormat::PNG);

    $result = $this->decode($bytes);
    $this->assertSame('pngload_buffer', $result->get('vips-loader'));
    $this->assertSame(32, $result->width);
    $this->assertSame(24, $result->height);
  }

  #[Test]
  public function itKeepsAnimatedImageAnimatedWhenFitting(): void {
    $sourcePath = $this->workingDir . '/source.gif';

    $this->writeAnimatedGif($sourcePath, 100, 80, 3);

    $source = VipsImage::newFromFile($sourcePath);
    $this->assertSame(3, (int) $source->get('n-pages'));

    $bytes = $this->processor->process($this->streamSource($sourcePath), [new Fit(50, 40, false)], ImageFormat::GIF);

    $result = VipsImage::newFromBuffer($bytes, '', ['n' => -1]);
    $this->assertSame(3, (int) $result->get('n-pages'));
    $this->assertSame('gifload_buffer', $result->get('vips-loader'));
  }

  #[Test]
  public function itProcessesFromLocalPathWithoutBufferingTheWholeImage(): void {
    $sourcePath = $this->workingDir . '/source.png';

    VipsImage::black(800, 600, ['bands' => 3])->writeToFile($sourcePath);

    $temporaryBefore = $this->countVipsTempCopies();

    $bytes = $this->processor->process($this->pathSource($sourcePath), [new Fit(400, 300, false)], ImageFormat::PNG);

    $this->assertSame($temporaryBefore, $this->countVipsTempCopies());
    $result = $this->decode($bytes);
    $this->assertSame(400, $result->width);
    $this->assertSame(300, $result->height);
  }

  private function countVipsTempCopies(): int {
    $files = \glob(\sys_get_temp_dir() . '/slink_vips_*');

    return $files === false ? 0 : \count($files);
  }

  private function writeAnimatedGif(string $path, int $width, int $height, int $frames): void {
    $combined = VipsImage::black($width, $height, ['bands' => 3])->add(40)->cast('uchar');
    for ($i = 1; $i < $frames; $i++) {
      $page = VipsImage::black($width, $height, ['bands' => 3])->add(($i + 1) * 40)->cast('uchar');
      $combined = $combined->join($page, 'vertical');
    }

    $combined->set('page-height', $height);
    $combined->set('delay', array_fill(0, $frames, 100));
    $combined->set('loop', 0);

    $combined->writeToFile($path);
  }
}
