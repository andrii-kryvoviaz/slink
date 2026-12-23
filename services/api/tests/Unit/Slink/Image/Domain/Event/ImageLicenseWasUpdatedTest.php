<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain\Event;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Enum\License;
use Slink\Image\Domain\Event\ImageLicenseWasUpdated;
use Slink\Shared\Domain\ValueObject\ID;

final class ImageLicenseWasUpdatedTest extends TestCase {
    #[Test]
    public function itConvertsToPayload(): void {
        $id = ID::generate();
        $license = License::CC_BY_SA;
        $event = new ImageLicenseWasUpdated($id, $license);

        $payload = $event->toPayload();

        $this->assertArrayHasKey('uuid', $payload);
        $this->assertArrayHasKey('license', $payload);
        $this->assertEquals($id->toString(), $payload['uuid']);
        $this->assertEquals('cc-by-sa', $payload['license']);
    }

    #[Test]
    public function itConvertsToPayloadWithNullLicense(): void {
        $id = ID::generate();
        $event = new ImageLicenseWasUpdated($id, null);

        $payload = $event->toPayload();

        $this->assertArrayHasKey('uuid', $payload);
        $this->assertArrayHasKey('license', $payload);
        $this->assertEquals($id->toString(), $payload['uuid']);
        $this->assertNull($payload['license']);
    }

    #[Test]
    public function itCreatesFromPayload(): void {
        $uuid = ID::generate()->toString();
        $payload = [
            'uuid' => $uuid,
            'license' => 'cc-by-nc',
        ];

        $event = ImageLicenseWasUpdated::fromPayload($payload);

        $this->assertEquals($uuid, $event->id->toString());
        $this->assertEquals(License::CC_BY_NC, $event->license);
    }

    #[Test]
    public function itCreatesFromPayloadWithNullLicense(): void {
        $uuid = ID::generate()->toString();
        $payload = [
            'uuid' => $uuid,
            'license' => null,
        ];

        $event = ImageLicenseWasUpdated::fromPayload($payload);

        $this->assertEquals($uuid, $event->id->toString());
        $this->assertNull($event->license);
    }

    #[Test]
    public function itCreatesFromPayloadWithMissingLicense(): void {
        $uuid = ID::generate()->toString();
        $payload = [
            'uuid' => $uuid,
        ];

        $event = ImageLicenseWasUpdated::fromPayload($payload);

        $this->assertEquals($uuid, $event->id->toString());
        $this->assertNull($event->license);
    }

    #[Test]
    public function itHandlesInvalidLicenseGracefully(): void {
        $uuid = ID::generate()->toString();
        $payload = [
            'uuid' => $uuid,
            'license' => 'invalid-license',
        ];

        $event = ImageLicenseWasUpdated::fromPayload($payload);

        $this->assertEquals($uuid, $event->id->toString());
        $this->assertNull($event->license);
    }

    #[Test]
    public function itHandlesNonStringLicenseInPayload(): void {
        $uuid = ID::generate()->toString();
        $payload = [
            'uuid' => $uuid,
            'license' => 123,
        ];

        $event = ImageLicenseWasUpdated::fromPayload($payload);

        $this->assertNull($event->license);
    }
}
