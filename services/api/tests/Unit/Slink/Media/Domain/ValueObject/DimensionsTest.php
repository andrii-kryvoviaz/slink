<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain\ValueObject;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\ValueObject\Dimensions;

final class DimensionsTest extends TestCase {
    #[Test]
    public function itThrowsExceptionForZeroWidth(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Width and height must be positive integers');

        new Dimensions(0, 600);
    }

    #[Test]
    public function itThrowsExceptionForZeroHeight(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Width and height must be positive integers');

        new Dimensions(800, 0);
    }

    #[Test]
    public function itThrowsExceptionForNegativeWidth(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Width and height must be positive integers');

        new Dimensions(-800, 600);
    }

    #[Test]
    public function itThrowsExceptionForNegativeHeight(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Width and height must be positive integers');

        new Dimensions(800, -600);
    }

    #[Test]
    #[TestWith([0, 800, 600])]
    #[TestWith([180, 800, 600])]
    #[TestWith([45, 800, 600])]
    #[TestWith([90, 600, 800])]
    #[TestWith([-90, 600, 800])]
    #[TestWith([270, 600, 800])]
    #[TestWith([-270, 600, 800])]
    public function itSwapsItsSidesOnAQuarterTurn(int $rotation, int $width, int $height): void {
        $this->assertEquals(new Dimensions($width, $height), new Dimensions(800, 600)->turned($rotation));
    }
}
