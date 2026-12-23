<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\ValueObject\ImageDimensions;

final class ImageDimensionsTest extends TestCase {
    #[Test]
    public function itThrowsExceptionForZeroWidth(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Width and height must be positive integers');

        new ImageDimensions(0, 600);
    }

    #[Test]
    public function itThrowsExceptionForZeroHeight(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Width and height must be positive integers');

        new ImageDimensions(800, 0);
    }

    #[Test]
    public function itThrowsExceptionForNegativeWidth(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Width and height must be positive integers');

        new ImageDimensions(-800, 600);
    }

    #[Test]
    public function itThrowsExceptionForNegativeHeight(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Width and height must be positive integers');

        new ImageDimensions(800, -600);
    }
}
