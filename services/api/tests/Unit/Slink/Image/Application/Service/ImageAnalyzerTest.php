<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\ImageAnalyzer;
use Slink\Image\Application\Service\ImageCapabilityChecker;
use Slink\Image\Domain\Service\ImageInspectorInterface;
use Slink\Image\Domain\ValueObject\AnimatedImageInfo;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\FileSystem\Checksum;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Traits\FixturePathTrait;

final class ImageAnalyzerTest extends TestCase {
    use FixturePathTrait;
    private ImageCapabilityChecker $capabilityChecker;
    private ImageInspectorInterface $imageInspector;
    private ImageAnalyzer $analyzer;

    /**
     * @throws Exception
     */
    protected function setUp(): void {
        parent::setUp();

        $this->capabilityChecker = $this->createStub(ImageCapabilityChecker::class);
        $this->imageInspector = $this->createStub(ImageInspectorInterface::class);
        $this->analyzer = new ImageAnalyzer($this->capabilityChecker, $this->imageInspector);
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
    public function itChecksExifProfileSupport(): void {
        $mimeType = 'image/jpeg';

        $capabilityChecker = $this->createMock(ImageCapabilityChecker::class);
        $capabilityChecker
            ->expects($this->once())
            ->method('supportsExifProfile')
            ->with($mimeType)
            ->willReturn(true);

        $analyzer = new ImageAnalyzer($capabilityChecker, $this->imageInspector);
        $result = $analyzer->supportsExifProfile($mimeType);

        $this->assertTrue($result);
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

    #[Test]
    public function itDetectsAnimatedImage(): void {
        $content = 'animated-image-bytes';

        $imageInspector = $this->createMock(ImageInspectorInterface::class);
        $imageInspector
            ->expects($this->once())
            ->method('getAnimatedImageInfo')
            ->with($content)
            ->willReturn(AnimatedImageInfo::animated(10));

        $analyzer = new ImageAnalyzer($this->capabilityChecker, $imageInspector);
        $result = $analyzer->isAnimated($content);

        $this->assertTrue($result);
    }

    #[Test]
    public function itDetectsNonAnimatedImage(): void {
        $content = 'static-image-bytes';

        $imageInspector = $this->createMock(ImageInspectorInterface::class);
        $imageInspector
            ->expects($this->once())
            ->method('getAnimatedImageInfo')
            ->with($content)
            ->willReturn(AnimatedImageInfo::static());

        $analyzer = new ImageAnalyzer($this->capabilityChecker, $imageInspector);
        $result = $analyzer->isAnimated($content);

        $this->assertFalse($result);
    }
}
