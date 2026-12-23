<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\ValueObject\ImageMetadata;

final class ImageMetadataTest extends TestCase {
  #[Test]
  public function itComparesEveryFieldIncludingTheHash(): void {
    $metadata = new ImageMetadata(1024, 'image/png', 64, 48, 'first');

    self::assertTrue($metadata->equals(new ImageMetadata(1024, 'image/png', 64, 48, 'first')));
    self::assertFalse($metadata->equals(new ImageMetadata(1024, 'image/png', 64, 48, 'second')));
    self::assertFalse($metadata->equals(new ImageMetadata(1024, 'image/png', 65, 48, 'first')));
  }
}
