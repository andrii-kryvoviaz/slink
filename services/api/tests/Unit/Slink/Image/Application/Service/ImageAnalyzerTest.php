<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\ImageAnalyzer;
use Slink\Media\Domain\Exception\UnreadableImageException;
use Slink\Image\Domain\Service\ImageInspectorInterface;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Support\WiresVipsProcessor;
use Tests\Traits\FixturePathTrait;

final class ImageAnalyzerTest extends TestCase {
    use FixturePathTrait;
    use WiresVipsProcessor;

    #[Test]
    public function itAnalyzesImageFile(): void {
        $testImagePath = $this->getFixturePath('test.jpg');
        $file = $this->createStub(File::class);
        $file->method('getPathname')->willReturn($testImagePath);

        $result = new ImageAnalyzer($this->createVipsProcessor())->analyze($file, ImageFormat::JPEG);

        $this->assertEquals(new Image(new Dimensions(100, 100)), $result);
    }

    #[Test]
    public function itTakesTheSizeTheInspectorFinds(): void {
        $this->assertEquals(new Image(new Dimensions(32, 20)), $this->unreadable(ImageFormat::GIF, new Dimensions(32, 20)));
    }

    #[Test]
    public function itRefusesAnImageWhoseSizeNobodyCanRead(): void {
        $this->expectException(UnreadableImageException::class);

        $this->unreadable(ImageFormat::JPEG, null);
    }

    #[Test]
    public function itAcceptsAVectorImageWithoutASize(): void {
        $this->assertEquals(new Image(null), $this->unreadable(ImageFormat::SVG, null));
    }

    private function unreadable(ImageFormat $format, ?Dimensions $dimensions): Image {
        $file = $this->createStub(File::class);
        $file->method('getPathname')->willReturn('/tmp/invalid.jpg');

        $inspector = $this->createStub(ImageInspectorInterface::class);
        $inspector->method('dimensions')->willReturn($dimensions);

        return new ImageAnalyzer($inspector)->analyze($file, $format);
    }
}
