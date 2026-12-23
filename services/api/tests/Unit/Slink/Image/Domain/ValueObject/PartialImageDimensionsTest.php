<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\ValueObject\PartialImageDimensions;

final class PartialImageDimensionsTest extends TestCase {
    #[Test]
    public function itThrowsExceptionWhenNoDimensionsProvided(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('At least one dimension (width or height) must be specified');

        new PartialImageDimensions(null, null);
    }

    #[Test]
    public function itThrowsExceptionForZeroWidth(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Width must be a positive integer when provided');

        new PartialImageDimensions(0, 600);
    }

    #[Test]
    public function itThrowsExceptionForNegativeWidth(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Width must be a positive integer when provided');

        new PartialImageDimensions(-800, 600);
    }

    #[Test]
    public function itThrowsExceptionForZeroHeight(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Height must be a positive integer when provided');

        new PartialImageDimensions(800, 0);
    }

    #[Test]
    public function itThrowsExceptionForNegativeHeight(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Height must be a positive integer when provided');

        new PartialImageDimensions(800, -600);
    }

    #[Test]
    public function itResolvesToSquareCropWithWidth(): void {
        $dimensions = new PartialImageDimensions(400, null);
        $resolved = $dimensions->resolveToSquareCrop();

        $this->assertEquals(400, $resolved->getWidth());
        $this->assertEquals(400, $resolved->getHeight());
    }

    #[Test]
    public function itResolvesToSquareCropWithHeight(): void {
        $dimensions = new PartialImageDimensions(null, 300);
        $resolved = $dimensions->resolveToSquareCrop();

        $this->assertEquals(300, $resolved->getWidth());
        $this->assertEquals(300, $resolved->getHeight());
    }

    #[Test]
    public function itResolvesToSquareCropWithBothDimensions(): void {
        $dimensions = new PartialImageDimensions(800, 600);
        $resolved = $dimensions->resolveToSquareCrop();

        $this->assertEquals(800, $resolved->getWidth());
        $this->assertEquals(600, $resolved->getHeight());
    }
}
