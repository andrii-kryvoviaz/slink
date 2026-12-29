<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\ImageAnalyzer;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\FileSystem\Checksum;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Traits\FixturePathTrait;

final class ImageAnalyzerTest extends TestCase {
    use FixturePathTrait;
    private ImageAnalyzer $analyzer;

    protected function setUp(): void {
        parent::setUp();

        $this->analyzer = new ImageAnalyzer();
    }

    #[Test]
    public function itAnalyzesImageFile(): void {
        $testImagePath = $this->getFixturePath('test.jpg');
        $file = $this->createStub(File::class);
        $file->method('getPathname')->willReturn($testImagePath);
        $file->method('getMimeType')->willReturn('image/jpeg');
        $file->method('getSize')->willReturn(1024);

        $result = $this->analyzer->analyze($file, Checksum::ofContent('picture'));

        $this->assertEquals(
            new MediaMetadata(1024, 'image/jpeg', new Image(100, 100), Checksum::ofContent('picture')->toString()),
            $result,
        );
    }

    #[Test]
    public function itReturnsZeroDimensionsWhenGetImageSizeFails(): void {
        $file = $this->createStub(File::class);
        $file->method('getPathname')->willReturn('/tmp/invalid.jpg');
        $file->method('getMimeType')->willReturn('image/jpeg');
        $file->method('getSize')->willReturn(1024);

        $originalErrorReporting = error_reporting(0);
        $result = $this->analyzer->analyze($file, Checksum::ofContent('picture'));
        error_reporting($originalErrorReporting);

        $this->assertEquals(new Image(0, 0), $result->getKind());
    }
}
