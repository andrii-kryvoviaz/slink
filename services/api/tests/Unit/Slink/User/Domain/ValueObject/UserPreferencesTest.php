<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\User\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Enum\License;
use Slink\User\Domain\Enum\ExifMetadataPreference;
use Slink\User\Domain\Enum\LandingPage;
use Slink\User\Domain\ValueObject\UserPreferences;

#[Group('sc-1227')]
final class UserPreferencesTest extends TestCase {
    #[Test]
    public function itCreatesEmptyPreferences(): void {
        $preferences = UserPreferences::empty();

        $this->assertSame(License::AllRightsReserved, $preferences->getDefaultLicense());
        $this->assertNull($preferences->getDefaultLandingPage());
    }

    #[Test]
    public function itAppliesChanges(): void {
        $preferences = UserPreferences::fromPayload(['license.default' => 'cc0']);

        $updated = $preferences->applyChanges(['navigation.landingPage' => 'upload']);

        $this->assertEquals(License::CC0, $updated->getDefaultLicense());
        $this->assertEquals(LandingPage::Upload, $updated->getDefaultLandingPage());
    }

    #[Test]
    public function itCreatesFromPayload(): void {
        $payload = ['license.default' => 'cc-by-sa'];

        $preferences = UserPreferences::fromPayload($payload);

        $this->assertEquals(License::CC_BY_SA, $preferences->getDefaultLicense());
    }

    #[Test]
    public function itCreatesFromPayloadWithLandingPage(): void {
        $payload = ['navigation.landingPage' => 'upload'];

        $preferences = UserPreferences::fromPayload($payload);

        $this->assertEquals(LandingPage::Upload, $preferences->getDefaultLandingPage());
    }

    #[Test]
    #[TestWith(['invalid-license'], 'invalid')]
    #[TestWith([null], 'stored null')]
    public function itFallsBackToAllRightsReservedForUnusableLicense(?string $license): void {
        $preferences = UserPreferences::fromPayload(['license.default' => $license]);

        $this->assertSame(License::AllRightsReserved, $preferences->getDefaultLicense());
    }

    #[Test]
    public function itDefaultsExternalUploadAutoPublishToFalseFromNullPayload(): void {
        $preferences = UserPreferences::fromPayload(['media.externalUploadAutoPublish' => null]);

        $this->assertFalse($preferences->getExternalUploadAutoPublish());
    }

    #[Test]
    public function itDefaultsExternalUploadAutoPublishToFalseFromEmptyPayload(): void {
        $preferences = UserPreferences::fromPayload([]);

        $this->assertFalse($preferences->getExternalUploadAutoPublish());
    }

    #[Test]
    public function itRoundTripsExternalUploadAutoPublishThroughPayload(): void {
        $preferences = UserPreferences::empty()->applyChanges(['media.externalUploadAutoPublish' => true]);

        $payload = $preferences->toPayload();

        $this->assertArrayHasKey('media.externalUploadAutoPublish', $payload);
        $this->assertTrue($payload['media.externalUploadAutoPublish']);

        $restored = UserPreferences::fromPayload($payload);

        $this->assertTrue($restored->getExternalUploadAutoPublish());
    }

    #[Test]
    public function itResolvesPreferencesStoredUnderTheOldKeys(): void {
        $preferences = UserPreferences::fromPayload([
            'image.defaultVisibility' => 'public',
            'image.externalUploadAutoPublish' => true,
        ]);

        $this->assertTrue($preferences->resolveVisibility(false));
        $this->assertTrue($preferences->getExternalUploadAutoPublish());
        $this->assertEquals([
            'media.defaultVisibility' => 'public',
            'media.externalUploadAutoPublish' => true,
        ], $preferences->toPayload());
    }

    #[Test]
    public function itAppliesExternalUploadAutoPublishChange(): void {
        $preferences = UserPreferences::fromPayload(['media.externalUploadAutoPublish' => false]);

        $updated = $preferences->applyChanges(['media.externalUploadAutoPublish' => true]);

        $this->assertTrue($updated->getExternalUploadAutoPublish());
    }

    #[Test]
    public function itDoesNotClearExternalUploadAutoPublishWhenNullApplied(): void {
        $preferences = UserPreferences::fromPayload(['media.externalUploadAutoPublish' => true]);

        $updated = $preferences->applyChanges(['media.externalUploadAutoPublish' => null]);

        $this->assertTrue($updated->getExternalUploadAutoPublish());
    }

    #[Test]
    public function itDefaultsExifMetadataPreferenceToDefaultFromNullPayload(): void {
        $preferences = UserPreferences::fromPayload(['image.stripExifMetadataOverride' => null]);

        $this->assertSame(ExifMetadataPreference::Default, $preferences->getExifMetadataPreference());
    }

    #[Test]
    public function itDefaultsExifMetadataPreferenceToDefaultFromEmptyPayload(): void {
        $preferences = UserPreferences::fromPayload([]);

        $this->assertSame(ExifMetadataPreference::Default, $preferences->getExifMetadataPreference());
    }

    #[Test]
    public function itDefaultsExifMetadataPreferenceToDefaultFromInvalidPayload(): void {
        $preferences = UserPreferences::fromPayload(['image.stripExifMetadataOverride' => 'invalid']);

        $this->assertSame(ExifMetadataPreference::Default, $preferences->getExifMetadataPreference());
    }

    #[Test]
    public function itRoundTripsExifMetadataPreferenceThroughPayload(): void {
        $preferences = UserPreferences::empty()->applyChanges(['image.stripExifMetadataOverride' => 'strip']);

        $payload = $preferences->toPayload();

        $this->assertArrayHasKey('image.stripExifMetadataOverride', $payload);
        $this->assertSame('strip', $payload['image.stripExifMetadataOverride']);

        $restored = UserPreferences::fromPayload($payload);

        $this->assertSame(ExifMetadataPreference::Strip, $restored->getExifMetadataPreference());
    }

    #[Test]
    public function itOverwritesExifMetadataPreferenceWhenDefaultApplied(): void {
        $preferences = UserPreferences::fromPayload(['image.stripExifMetadataOverride' => 'strip']);

        $updated = $preferences->applyChanges(['image.stripExifMetadataOverride' => 'default']);

        $this->assertSame(ExifMetadataPreference::Default, $updated->getExifMetadataPreference());
    }

    /**
     * @param array<string, string> $payload
     */
    #[Test]
    #[TestWith([['media.defaultVisibility' => 'public'], false, true], 'public wins over requested private')]
    #[TestWith([['media.defaultVisibility' => 'private'], true, false], 'private wins over requested public')]
    #[TestWith([[], true, true], 'unset follows requested public')]
    #[TestWith([[], false, false], 'unset follows requested private')]
    public function itResolvesVisibility(array $payload, bool $requested, bool $expected): void {
        $this->assertSame($expected, UserPreferences::fromPayload($payload)->resolveVisibility($requested));
    }
}
