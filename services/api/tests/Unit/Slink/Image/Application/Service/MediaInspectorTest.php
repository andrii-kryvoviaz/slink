<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\MediaInspector;
use Slink\Image\Domain\Service\ImageInspectorInterface;
use Slink\Image\Domain\ValueObject\AnimatedImageInfo;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;

final class MediaInspectorTest extends TestCase {
  #[Test]
  #[TestWith([ImageFormat::GIF, 'moving', true])]
  #[TestWith([ImageFormat::GIF, 'still', false])]
  #[TestWith([ImageFormat::GIF, null, false])]
  #[TestWith([ImageFormat::GIF, '', false])]
  #[TestWith([ImageFormat::JPEG, 'moving', false])]
  public function itDetectsAnimationFromTheStoredFile(ImageFormat $format, ?string $content, bool $expected): void {
    $images = $this->createStub(StoreInterface::class);
    $images->method('read')->willReturn($content);
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('images')->willReturn($images);
    $inspector = $this->createStub(ImageInspectorInterface::class);
    $inspector->method('getAnimatedImageInfo')->willReturnMap([
      ['moving', AnimatedImageInfo::animated(10)],
      ['still', AnimatedImageInfo::static()],
    ]);

    self::assertSame($expected, new MediaInspector($inspector, $storage)->isAnimated(Key::parse('picture.gif'), $format));
  }
}
