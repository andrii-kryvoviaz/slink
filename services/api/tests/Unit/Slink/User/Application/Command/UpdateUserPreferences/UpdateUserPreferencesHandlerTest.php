<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\User\Application\Command\UpdateUserPreferences;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Enum\License;
use Slink\Shared\Application\Lock\ResourceLock;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Command\UpdateUserPreferences\UpdateUserPreferencesCommand;
use Slink\User\Application\Command\UpdateUserPreferences\UpdateUserPreferencesHandler;
use Slink\User\Domain\Enum\ExifMetadataPreference;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\Event\UserLicenseWasSynced;
use Slink\User\Domain\Event\UserPreferencesWasUpdated;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\User;
use Slink\User\Domain\ValueObject\Auth\HashedPassword;
use Slink\User\Domain\ValueObject\DisplayName;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\Username;
use Slink\User\Domain\ValueObject\UserPreferences;
use Slink\User\Infrastructure\ReadModel\View\UserPreferencesView;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Tests\Support\MemoryProvider;

#[Group('sc-1227')]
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

        $handler = new UpdateUserPreferencesHandler($userStore, new MemoryProvider(['media.enableLicensing' => true]), $this->normalizer(), $this->lock());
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

        $handler = new UpdateUserPreferencesHandler($userStore, new MemoryProvider(['media.enableLicensing' => true]), $this->normalizer(), $this->lock());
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

        $handler = new UpdateUserPreferencesHandler($userStore, new MemoryProvider(['media.enableLicensing' => true]), $this->normalizer(), $this->lock());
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
                    'media.defaultVisibility',
                    'display.language',
                    'display.theme',
                    'media.externalUploadAutoPublish',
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

        $handler = new UpdateUserPreferencesHandler($userStore, new MemoryProvider(['media.enableLicensing' => true]), $this->normalizer(), $this->lock());
        $handler($command, $userId);
    }

    #[Test]
    public function itHoldsThePreferencesLockFromLoadThroughStore(): void {
        $userId = ID::generate()->toString();
        $lockFactory = new LockFactory(new InMemoryStore());
        $command = new UpdateUserPreferencesCommand(defaultLicense: 'cc0', syncLicenseToImages: true);

        $isLockedByAnotherRequest = function () use ($lockFactory, $userId): bool {
            $competing = $lockFactory->createLock('user-preferences-' . $userId);

            if (!$competing->acquire()) {
                return true;
            }

            $competing->release();

            return false;
        };

        $lockedWhile = [];

        $user = $this->createStub(User::class);
        $user->method('getPreferences')->willReturn(UserPreferences::empty());

        $userStore = $this->createStub(UserStoreRepositoryInterface::class);
        $userStore->method('get')->willReturnCallback(
            function () use (&$lockedWhile, $isLockedByAnotherRequest, $user): User {
                $lockedWhile['load'] = $isLockedByAnotherRequest();

                return $user;
            },
        );
        $userStore->method('store')->willReturnCallback(
            function () use (&$lockedWhile, $isLockedByAnotherRequest): void {
                $lockedWhile['store'] = $isLockedByAnotherRequest();
            },
        );

        $handler = new UpdateUserPreferencesHandler($userStore, new MemoryProvider(['media.enableLicensing' => true]), $this->normalizer(), new ResourceLock($lockFactory));
        $handler($command, $userId);

        $this->assertSame(['load' => true, 'store' => true], $lockedWhile);
        $this->assertFalse($isLockedByAnotherRequest());
    }

    private function hydratedUser(ID $userId): User {
        $view = new UserView(
            $userId->toString(),
            Email::fromString('owner@local.test'),
            Username::fromString('owneruser'),
            DisplayName::fromString('Owner User'),
            HashedPassword::none(),
            DateTime::now(),
            null,
            UserStatus::Active,
        );
        $preferences = UserPreferencesView::create(
            $userId->toString(),
            UserPreferences::fromPayload(['license.default' => 'cc-by']),
        );

        return User::fromView($view, [], $preferences, []);
    }

    /**
     * @return array<class-string, License>
     */
    private function recordedLicenses(UpdateUserPreferencesCommand $command, bool $licensing): array {
        $userId = ID::generate();
        $user = $this->hydratedUser($userId);

        $userStore = $this->createMock(UserStoreRepositoryInterface::class);
        $userStore->method('get')->willReturn($user);
        $userStore->expects($this->once())
            ->method('store')
            ->with($user);

        $handler = new UpdateUserPreferencesHandler(
            $userStore,
            new MemoryProvider(['media.enableLicensing' => $licensing]),
            $this->normalizer(),
            $this->lock(),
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

    private function lock(): ResourceLock {
        return new ResourceLock(new LockFactory(new InMemoryStore()));
    }

    private function normalizer(): NormalizerInterface {
        $metadata = new ClassMetadataFactory(new AttributeLoader());

        return new Serializer([new ObjectNormalizer($metadata, new MetadataAwareNameConverter($metadata))]);
    }
}
