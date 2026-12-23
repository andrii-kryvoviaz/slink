<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Image\Infrastructure\Service;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Infrastructure\Service\VipsImageProcessor;
use Tests\Support\WiresVipsProcessor;

final class VipsImageProcessorExifTest extends TestCase {
  use WiresVipsProcessor;

  private VipsImageProcessor $processor;
  private string $testImagePath;
  private string $fixturesPath;

  protected function setUp(): void {
    parent::setUp();

    $this->processor = $this->createVipsProcessor();

    $this->fixturesPath = self::getFixturesPath();
    $this->testImagePath = $this->fixturesPath . '/test_with_exif.jpg';

    if (!is_dir($this->fixturesPath)) {
      mkdir($this->fixturesPath, 0777, true);
    }

    $this->createTestImageWithExif();
  }

  private static function getFixturesPath(): string {
    return dirname(__DIR__, 6) . '/fixtures';
  }

  private static function exiftoolAvailable(): bool {
    $output = [];
    $returnCode = 1;
    \exec('command -v exiftool', $output, $returnCode);

    return $returnCode === 0;
  }

  protected function tearDown(): void {
    if (file_exists($this->testImagePath)) {
      unlink($this->testImagePath);
    }
    parent::tearDown();
  }

  #[Test]
  public function itRemovesXmpData(): void {
    if (!self::exiftoolAvailable()) {
      $this->markTestSkipped('exiftool is not available');
    }

    $this->assertFileExists($this->testImagePath);

    exec(sprintf('exiftool -XMP:all="TestXMP" -overwrite_original %s', escapeshellarg($this->testImagePath)));
    
    exec(sprintf('exiftool %s | grep -i xmp', escapeshellarg($this->testImagePath)), $xmpBefore);
    $hasXmpBefore = !empty($xmpBefore);
    
    if ($hasXmpBefore) {
      $this->processor->stripMetadata($this->testImagePath);
      
      exec(sprintf('exiftool %s | grep -i xmp', escapeshellarg($this->testImagePath)), $xmpAfter);
      
      $this->assertEmpty($xmpAfter, 'XMP data should be removed after stripping');
    } else {
      $this->markTestSkipped('Could not add XMP data to test image');
    }
  }

  private function createTestImageWithExif(): void {
    $image = VipsImage::black(800, 600, ['bands' => 3]);
    
    $exifIfd0 = pack('n', 1) .
                pack('n', 0x0112) .
                pack('n', 3) .
                pack('N', 1) .
                pack('n', 1) .
                pack('n', 0) .
                pack('N', 0);
    
    $exifHeader = "Exif\x00\x00II*\x00\x08\x00\x00\x00";
    $exifData = $exifHeader . $exifIfd0;
    
    $tempImagePath = $this->fixturesPath . '/temp_image.jpg';
    $image->jpegsave($tempImagePath, ['Q' => 90, 'strip' => false]);
    
    exec(sprintf(
      'exiftool -overwrite_original -Make="TestCamera" -Model="TestModel" -Orientation=1 %s 2>&1',
      escapeshellarg($tempImagePath)
    ), $output, $returnCode);
    
    if ($returnCode === 0 && file_exists($tempImagePath)) {
      rename($tempImagePath, $this->testImagePath);
    } else {
      $image->jpegsave($this->testImagePath, ['Q' => 90, 'strip' => false]);
    }
    
    if (file_exists($tempImagePath)) {
      unlink($tempImagePath);
    }
  }
}
