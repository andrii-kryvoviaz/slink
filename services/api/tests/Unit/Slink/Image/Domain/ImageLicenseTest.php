<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Event\MediaLicenseWasUpdated;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\ValueObject\ID;

final class ImageLicenseTest extends TestCase {
    #[Test]
    public function itCreatesImageWithLicense(): void {
        $id = ID::generate();
        $userId = ID::generate();
        $attributes = MediaAttributes::create('test.jpg', '');
        $metadata = new MediaMetadata(1024, 'image/jpeg', new Image(new Dimensions(800, 600)));
        $license = License::CC_BY;

        $image = Media::create($id, $userId, $attributes, $metadata, $license);

        $events = $image->releaseEvents();
        $this->assertCount(1, $events);
    }

    #[Test]
    public function itUpdatesLicenseToNull(): void {
        $image = $this->createTestImage(License::CC_BY);

        $image->updateLicense(null);

        $events = $image->releaseEvents();
        $licenseEvent = array_filter($events, fn($e) => $e instanceof MediaLicenseWasUpdated);
        $this->assertCount(1, $licenseEvent);
    }

    #[Test]
    public function itUpdatesFromOneLicenseToAnother(): void {
        $image = $this->createTestImage(License::AllRightsReserved);
        
        $image->updateLicense(License::PublicDomain);

        $events = $image->releaseEvents();
        $licenseEvents = array_filter($events, fn($e) => $e instanceof MediaLicenseWasUpdated);
        $this->assertCount(1, $licenseEvents);
        
        $event = array_values($licenseEvents)[0];
        $this->assertEquals(License::PublicDomain, $event->license);
    }

    private function createTestImage(?License $initialLicense = null): Media {
        $id = ID::generate();
        $userId = ID::generate();
        $attributes = MediaAttributes::create('test.jpg', '');
        $metadata = new MediaMetadata(1024, 'image/jpeg', new Image(new Dimensions(800, 600)));

        $image = Media::create($id, $userId, $attributes, $metadata, $initialLicense);
        $image->releaseEvents();

        return $image;
    }
}
