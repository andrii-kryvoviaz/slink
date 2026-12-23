<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\Security\Voter;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Tests\Support\MemoryProvider;

final class GuestAccessVoterTest extends TestCase {
  
  #[Test]
  #[TestWith([GuestAccessVoter::GUEST_UPLOAD_ALLOWED])]
  #[TestWith([GuestAccessVoter::GUEST_VIEW_ALLOWED])]
  #[TestWith([GuestAccessVoter::GUEST_MEDIA_SHARE_ALLOWED])]
  #[TestWith([GuestAccessVoter::GUEST_COLLECTION_SHARE_ALLOWED])]
  public function itGrantsAccessToAuthenticatedUsersWithoutReadingSettings(string $attribute): void {
    $configProvider = $this->createMock(ConfigurationProviderInterface::class);
    $configProvider->expects($this->never())->method('get');

    $token = $this->createStub(TokenInterface::class);
    $token->method('getUser')->willReturn($this->createStub(UserInterface::class));

    $voter = new GuestAccessVoter($configProvider);

    $this->assertSame(GuestAccessVoter::ACCESS_GRANTED, $voter->vote($token, null, [$attribute]));
  }

  #[Test]
  #[TestWith([GuestAccessVoter::GUEST_UPLOAD_ALLOWED, 'access.allowGuestUploads', true, GuestAccessVoter::ACCESS_GRANTED])]
  #[TestWith([GuestAccessVoter::GUEST_UPLOAD_ALLOWED, 'access.allowGuestUploads', false, GuestAccessVoter::ACCESS_DENIED])]
  #[TestWith([GuestAccessVoter::GUEST_VIEW_ALLOWED, 'access.allowUnauthenticatedAccess', true, GuestAccessVoter::ACCESS_GRANTED])]
  #[TestWith([GuestAccessVoter::GUEST_VIEW_ALLOWED, 'access.allowUnauthenticatedAccess', false, GuestAccessVoter::ACCESS_DENIED])]
  #[TestWith([GuestAccessVoter::GUEST_MEDIA_SHARE_ALLOWED, 'access.requireAuthForMediaShares', false, GuestAccessVoter::ACCESS_GRANTED])]
  #[TestWith([GuestAccessVoter::GUEST_MEDIA_SHARE_ALLOWED, 'access.requireAuthForMediaShares', true, GuestAccessVoter::ACCESS_DENIED])]
  #[TestWith([GuestAccessVoter::GUEST_COLLECTION_SHARE_ALLOWED, 'access.requireAuthForCollectionShares', false, GuestAccessVoter::ACCESS_GRANTED])]
  #[TestWith([GuestAccessVoter::GUEST_COLLECTION_SHARE_ALLOWED, 'access.requireAuthForCollectionShares', true, GuestAccessVoter::ACCESS_DENIED])]
  public function itFollowsTheMatchingSettingForGuests(string $attribute, string $setting, bool $value, int $expected): void {
    $configProvider = new MemoryProvider([$setting => $value]);

    $token = $this->createStub(TokenInterface::class);
    $token->method('getUser')->willReturn(null);

    $voter = new GuestAccessVoter($configProvider);

    $this->assertSame($expected, $voter->vote($token, null, [$attribute]));
  }

  #[Test]
  public function itAbstainsForUnsupportedAttribute(): void {
    $voter = new GuestAccessVoter(new MemoryProvider());
    $token = $this->createStub(TokenInterface::class);
    
    $result = $voter->vote($token, null, ['UNSUPPORTED_ATTRIBUTE']);
    
    $this->assertEquals(GuestAccessVoter::ACCESS_ABSTAIN, $result);
  }
}
