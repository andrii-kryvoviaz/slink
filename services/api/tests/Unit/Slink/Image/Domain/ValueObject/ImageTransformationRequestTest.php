<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\ValueObject\ImageTransformationRequest;
use Slink\Image\Domain\ValueObject\ImageOptions;

final class ImageTransformationRequestTest extends TestCase {
    #[Test]
    public function itCreatesFromImageOptions(): void {
        $imageOptions = ImageOptions::fromPayload([
            'fileName' => 'test.jpg',
            'mimeType' => 'image/jpeg',
            'width' => 800,
            'height' => 600,
            'quality' => 90,
            'crop' => true,
            'filter' => 'sepia'
        ]);

        $request = ImageTransformationRequest::fromImageOptions($imageOptions);

        $targetDimensions = $request->getTargetDimensions();
        $partialDimensions = $request->getPartialDimensions();

        $this->assertNotNull($targetDimensions);
        $this->assertNotNull($partialDimensions);
        $this->assertEquals(800, $targetDimensions->getWidth());
        $this->assertEquals(600, $targetDimensions->getHeight());
        $this->assertEquals(800, $partialDimensions->getWidth());
        $this->assertEquals(600, $partialDimensions->getHeight());
        $this->assertTrue($request->shouldCrop());
        $this->assertEquals(90, $request->getQuality());
        $this->assertEquals('sepia', $request->getFilter());
    }

    #[Test]
    public function itCreatesFromImageOptionsWithPartialDimensions(): void {
        $imageOptions = ImageOptions::fromPayload([
            'fileName' => 'test.jpg',
            'mimeType' => 'image/jpeg',
            'width' => 800,
            'quality' => 85
        ]);

        $request = ImageTransformationRequest::fromImageOptions($imageOptions);

        $partialDimensions = $request->getPartialDimensions();
        
        $this->assertNull($request->getTargetDimensions());
        $this->assertNotNull($partialDimensions);
        $this->assertEquals(800, $partialDimensions->getWidth());
        $this->assertNull($partialDimensions->getHeight());
        $this->assertFalse($request->shouldCrop());
        $this->assertEquals(85, $request->getQuality());
    }

    #[Test]
    public function itCreatesFromImageOptionsWithNoTransformations(): void {
        $imageOptions = ImageOptions::fromPayload([
            'fileName' => 'test.jpg',
            'mimeType' => 'image/jpeg'
        ]);

        $request = ImageTransformationRequest::fromImageOptions($imageOptions);

        $this->assertNull($request->getTargetDimensions());
        $this->assertNull($request->getPartialDimensions());
        $this->assertFalse($request->shouldCrop());
        $this->assertNull($request->getQuality());
    }

    #[Test]
    public function itCreatesFromImageOptionsWithFilter(): void {
        $imageOptions = ImageOptions::fromPayload([
            'fileName' => 'test.jpg',
            'mimeType' => 'image/jpeg',
            'filter' => 'sepia'
        ]);

        $this->assertEquals('sepia', $imageOptions->getFilter());
        $this->assertTrue($imageOptions->isModified());
        $this->assertFalse($imageOptions->isEmpty());
    }
}
