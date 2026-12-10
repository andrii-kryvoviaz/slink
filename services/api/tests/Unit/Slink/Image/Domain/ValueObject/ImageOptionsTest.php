<?php

declare(strict_types=1);

namespace Slink\Tests\Unit\Slink\Image\Domain\ValueObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\ValueObject\ImageOptions;

final class ImageOptionsTest extends TestCase {
  #[Test]
  public function itKeepsOriginalExtensionWhenFormatIsNotSet(): void {
    $options = ImageOptions::fromPayload([
      'fileName' => 'photo.png',
      'mimeType' => 'image/png',
      'width' => 400,
    ]);

    $this->assertSame('png', $options->key()->extension());
  }

  #[Test]
  public function itUsesRequestedFormatAsCacheExtension(): void {
    $options = ImageOptions::fromPayload([
      'fileName' => 'photo.png',
      'mimeType' => 'image/png',
      'format' => 'avif',
    ]);

    $this->assertSame('avif', $options->key()->extension());
    $this->assertStringStartsWith('photo-', $options->key()->toString());
  }

  #[Test]
  public function itUsesRequestedFormatEvenWhenSourceDiffers(): void {
    $options = ImageOptions::fromPayload([
      'fileName' => 'animation.gif',
      'mimeType' => 'image/gif',
      'format' => 'webp',
      'quality' => 80,
    ]);

    $this->assertSame('webp', $options->key()->extension());
    $this->assertStringNotContainsString('.gif', $options->key()->toString());
  }

  /**
   * @param array<string, mixed> $payload
   */
  #[Test]
  #[DataProvider('names')]
  public function itKeepsCacheNamesStable(array $payload, string $expected): void {
    $options = ImageOptions::fromPayload([...$payload, 'mimeType' => 'image/jpeg']);

    $this->assertSame($expected, $options->key()->toString());
  }

  /**
   * @return iterable<string, array{array<string, mixed>, string}>
   */
  public static function names(): iterable {
    yield 'width' => [['fileName' => 'photo.png', 'width' => 400], 'photo-w400.png'];
    yield 'format and quality' => [['fileName' => 'animation.gif', 'quality' => 80, 'format' => 'webp'], 'animation-q80-fwebp.webp'];
    yield 'crop' => [['fileName' => 'a1b2-c3.jpg', 'width' => 100, 'height' => 50, 'crop' => true], 'a1b2-c3-w100-h50-crop.jpg'];
    yield 'uncropped' => [['fileName' => 'a.jpg', 'width' => 100, 'crop' => false], 'a-w100.jpg'];
    yield 'filter' => [['fileName' => 'a.jpg', 'filter' => 'grayscale'], 'a-filtergrayscale.jpg'];
  }

  #[Test]
  public function itMatchesTheSourceKeyToTheStoredName(): void {
    $options = ImageOptions::fromPayload(['fileName' => 'photo.png', 'mimeType' => 'image/png']);

    $this->assertSame('photo.png', $options->source()->toString());
  }
}
