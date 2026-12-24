<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\User\Application\Command\UpdateUserPreferences;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Enum\License;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Command\UpdateUserPreferences\UpdateUserPreferencesCommand;
use Slink\User\Application\Command\UpdateUserPreferences\UpdateUserPreferencesHandler;
use Slink\User\Domain\Enum\ExifMetadataPreference;
use Slink\User\Domain\Event\UserLicenseWasSynced;
use Slink\User\Domain\Event\UserPreferencesWasUpdated;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\User;
use Slink\User\Domain\ValueObject\UserPreferences;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Tests\Support\MemoryProvider;

final class UpdateUserPreferencesHandlerTest extends TestCase {

    #[Test]
    public function itUpdatesUserPreferencesWithoutExistingPreferences(): void {
        $userId = ID::generate()->toString();
        $command = new UpdateUserPreferencesCommand(defaultLicense: 'cc-by', exifMetadataPreference: 'strip');

        $user = $this->createMock(User::class);
        $user->method('getPreferences')->willReturn(UserPreferences::empty());
        $user->expects($this->once())
            ->method('updatePreferences')
            ->with($this->callback(function ($prefs) {
                return $prefs instanceof UserPreferences
                    && $prefs->getDefaultLicense() === License::CC_BY
                    && $prefs->getExifMetadataPreference() === ExifMetadataPreference::Strip;
            }));

        $userStore = $this->createMock(UserStoreRepositoryInterface::class);

        $userStore->expects($this->once())
            ->method('get')
            ->with(ID::fromString($userId))
            ->willReturn($user);

        $userStore->expects($this->once())
            ->method('store')
            ->with($user);

        $user->expects($this->never())
            ->method('syncLicense');

        $handler = new UpdateUserPreferencesHandler($userStore, new MemoryProvider(['image.enableLicensing' => true]), $this->normalizer());
        $handler($command, $userId);
    }

    #[Test]
    public function itUpdatesUserPreferencesWithExistingPreferences(): void {
        $userId = ID::generate()->toString();
        $command = new UpdateUserPreferencesCommand(defaultLicense: 'cc-by-sa');

        $existingPrefs = UserPreferences::fromPayload(['license.default' => 'cc-by']);

        $user = $this->createMock(User::class);
        $user->method('getPreferences')->willReturn($existingPrefs);
        $user->expects($this->once())
            ->method('updatePreferences')
            ->with($this->callback(function ($prefs) {
                return $prefs instanceof UserPreferences
                    && $prefs->getDefaultLicense() === License::CC_BY_SA;
            }));

        $userStore = $this->createMock(UserStoreRepositoryInterface::class);

        $userStore->expects($this->once())
            ->method('get')
            ->with(ID::fromString($userId))
            ->willReturn($user);

        $userStore->expects($this->once())
            ->method('store')
            ->with($user);

        $handler = new UpdateUserPreferencesHandler($userStore, new MemoryProvider(['image.enableLicensing' => true]), $this->normalizer());
        $handler($command, $userId);
    }

    #[Test]
    public function itSyncsLicenseToImagesWhenRequested(): void {
        $command = new UpdateUserPreferencesCommand(defaultLicense: 'cc0', syncLicenseToImages: true);

        $this->assertSame(
            [UserPreferencesWasUpdated::class => License::CC0, UserLicenseWasSynced::class => License::CC0],
            $this->recordedLicenses($command, true),
        );
    }

    #[Test]
    public function itExcludesSyncTriggerFromTheChangeSetAndRespectsMergePatch(): void {
        $userId = ID::generate()->toString();
        $existingPrefs = UserPreferences::fromPayload([
            'license.default' => 'cc-by',
            'display.theme' => 'nord',
        ]);

        $command = new UpdateUserPreferencesCommand(displayTheme: null, syncLicenseToImages: true);

        $user = $this->createMock(User::class);
        $user->method('getPreferences')->willReturn($existingPrefs);
        $user->expects($this->once())
            ->method('updatePreferences')
            ->with($this->callback(function ($prefs) {
                return $prefs instanceof UserPreferences
                    && $prefs->toPayload() === [
                        'license.default' => 'cc-by',
                        'display.theme' => 'nord',
                    ];
            }));

        $userStore = $this->createMock(UserStoreRepositoryInterface::class);

        $userStore->expects($this->once())
            ->method('get')
            ->willReturn($user);

        $userStore->expects($this->once())
            ->method('store')
            ->with($user);

        $user->expects($this->once())
            ->method('syncLicense');

        $handler = new UpdateUserPreferencesHandler($userStore, new MemoryProvider(['image.enableLicensing' => true]), $this->normalizer());
        $handler($command, $userId);
    }

    #[Test]
    public function itSyncsTheStoredLicenseWhenOnlyTheTriggerIsSent(): void {
        $command = new UpdateUserPreferencesCommand(syncLicenseToImages: true);

        $this->assertSame(
            [UserPreferencesWasUpdated::class => License::CC_BY, UserLicenseWasSynced::class => License::CC_BY],
            $this->recordedLicenses($command, true),
        );
    }

    #[Test]
    public function itDoesNotSyncWhenLicensingIsDisabled(): void {
        $command = new UpdateUserPreferencesCommand(defaultLicense: 'cc0', syncLicenseToImages: true);

        $this->assertSame(
            [UserPreferencesWasUpdated::class => License::CC0],
            $this->recordedLicenses($command, false),
        );
    }

    #[Test]
    public function itDoesNotSyncWhenNotRequested(): void {
        $command = new UpdateUserPreferencesCommand(defaultLicense: 'cc0');

        $this->assertSame(
            [UserPreferencesWasUpdated::class => License::CC0],
            $this->recordedLicenses($command, true),
        );
    }

    #[Test]
    public function theChangeSetHoldsOnlyTheSubmittedPreferenceKeys(): void {
        $userId = ID::generate()->toString();
        $command = new UpdateUserPreferencesCommand(
            defaultLicense: 'cc-by',
            syncLicenseToImages: true,
            defaultLandingPage: 'upload',
            defaultVisibility: 'public',
            displayLanguage: 'de',
            displayTheme: 'nord',
            externalUploadAutoPublish: true,
            exifMetadataPreference: 'strip',
        );

        $user = $this->createMock(User::class);
        $user->method('getPreferences')->willReturn(UserPreferences::empty());
        $user->expects($this->once())
            ->method('updatePreferences')
            ->with($this->callback(function ($prefs) {
                $this->assertInstanceOf(UserPreferences::class, $prefs);
                $this->assertEqualsCanonicalizing([
                    'license.default',
                    'navigation.landingPage',
                    'image.defaultVisibility',
                    'display.language',
                    'display.theme',
                    'image.externalUploadAutoPublish',
                    'image.stripExifMetadataOverride',
                ], array_keys($prefs->toPayload()));

                return true;
            }));

        $userStore = $this->createMock(UserStoreRepositoryInterface::class);

        $userStore->expects($this->once())
            ->method('get')
            ->willReturn($user);

        $userStore->expects($this->once())
            ->method('store');

        $handler = new UpdateUserPreferencesHandler($userStore, new MemoryProvider(['image.enableLicensing' => true]), $this->normalizer());
        $handler($command, $userId);
    }

    /**
     * @return array<class-string, License>
     */
    private function recordedLicenses(UpdateUserPreferencesCommand $command, bool $licensing): array {
        $userId = ID::generate();
        $events = (static function () use ($userId): \Generator {
            yield new UserPreferencesWasUpdated($userId, UserPreferences::fromPayload(['license.default' => 'cc-by']));

            return 1;
        })();
        $user = User::reconstituteFromEvents($userId, $events);

        $userStore = $this->createMock(UserStoreRepositoryInterface::class);
        $userStore->method('get')->willReturn($user);
        $userStore->expects($this->once())
            ->method('store')
            ->with($user);

        $handler = new UpdateUserPreferencesHandler(
            $userStore,
            new MemoryProvider(['image.enableLicensing' => $licensing]),
            $this->normalizer(),
        );
        $handler($command, $userId->toString());

        $licenses = [];

        foreach ($user->releaseEvents() as $event) {
            if ($event instanceof UserPreferencesWasUpdated) {
                $licenses[$event::class] = $event->preferences->getDefaultLicense();
            }

            if ($event instanceof UserLicenseWasSynced) {
                $licenses[$event::class] = $event->license;
            }
        }

        return $licenses;
    }

    private function normalizer(): NormalizerInterface {
        $metadata = new ClassMetadataFactory(new AttributeLoader());

        return new Serializer([new ObjectNormalizer($metadata, new MetadataAwareNameConverter($metadata))]);
    }
}
