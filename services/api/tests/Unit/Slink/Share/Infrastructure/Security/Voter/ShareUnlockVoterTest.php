<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Infrastructure\Security\Voter;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Application\Service\ShareAdapterLocator;
use Slink\Share\Domain\Enum\ShareAccess;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Slink\Share\Domain\Share;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Share\Infrastructure\Security\Voter\ShareUnlockVoter;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Tests\Support\MemoryProvider;

final class ShareUnlockVoterTest extends TestCase {
  private const OTHER_ID = '660e8400-e29b-41d4-a716-446655440000';
  private const IMAGE_ID = '770e8400-e29b-41d4-a716-446655440000';
  private const COLLECTION_ID = '880e8400-e29b-41d4-a716-446655440000';

  /**
   * @param array<string, bool> $access
   */
  private function createVoter(array $access = []): ShareUnlockVoter {
    return new ShareUnlockVoter(
      new ShareAdapterLocator(new ServiceLocator([
        ResourceType::Image->value => fn() => $this->adapter(GuestAccessVoter::GUEST_MEDIA_SHARE_ALLOWED),
        ResourceType::Collection->value => fn() => $this->adapter(GuestAccessVoter::GUEST_COLLECTION_SHARE_ALLOWED),
      ])),
      new AccessDecisionManager([new GuestAccessVoter(new MemoryProvider($access))]),
    );
  }

  private function adapter(string $guestGate): ShareableMetaProviderInterface {
    $adapter = $this->createStub(ShareableMetaProviderInterface::class);
    $adapter->method('guestGate')->willReturn($guestGate);

    return $adapter;
  }

  private function token(string $userIdentifier): TokenInterface&Stub {
    $token = $this->createStub(TokenInterface::class);
    $token->method('getUserIdentifier')->willReturn($userIdentifier);

    if ($userIdentifier !== '') {
      $token->method('getUser')->willReturn($this->createStub(UserInterface::class));
    } else {
      $token->method('getUser')->willReturn(null);
    }

    return $token;
  }

  private function imageShareView(): ShareView&Stub {
    $share = $this->createStub(ShareView::class);
    $share->method('getResourceId')->willReturn(self::IMAGE_ID);
    $share->method('getResourceType')->willReturn(ResourceType::Image);

    return $share;
  }

  private function collectionShareView(): ShareView&Stub {
    $share = $this->createStub(ShareView::class);
    $share->method('getResourceId')->willReturn(self::COLLECTION_ID);
    $share->method('getResourceType')->willReturn(ResourceType::Collection);

    return $share;
  }

  private function imageShareAggregate(): Share {
    $share = $this->createStub(Share::class);
    $share->method('getResourceId')->willReturn(ID::fromString(self::IMAGE_ID));
    $share->method('getResourceType')->willReturn(ResourceType::Image);

    return $share;
  }

  #[Test]
  public function itAbstainsForUnsupportedAttribute(): void {
    $voter = $this->createVoter();
    $result = $voter->vote($this->token(''), $this->imageShareView(), [ShareAccess::Edit]);
    $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
  }

  #[Test]
  public function itAbstainsForUnsupportedSubject(): void {
    $voter = $this->createVoter();
    $result = $voter->vote($this->token(''), new \stdClass(), [ShareAccess::Unlock]);
    $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
  }

  #[Test]
  public function itGrantsUnlockToAnonymousOnMediaShareWhenMediaFlagOff(): void {
    $voter = $this->createVoter(['access.requireAuthForMediaShares' => false]);

    $result = $voter->vote($this->token(''), $this->imageShareView(), [ShareAccess::Unlock]);
    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itDeniesUnlockToAnonymousOnMediaShareWhenMediaFlagOn(): void {
    $voter = $this->createVoter(['access.requireAuthForMediaShares' => true]);

    $result = $voter->vote($this->token(''), $this->imageShareView(), [ShareAccess::Unlock]);
    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  #[Test]
  public function itGrantsUnlockToAnonymousOnCollectionShareWhenCollectionFlagOff(): void {
    $voter = $this->createVoter(['access.requireAuthForCollectionShares' => false]);

    $result = $voter->vote($this->token(''), $this->collectionShareView(), [ShareAccess::Unlock]);
    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itDeniesUnlockToAnonymousOnCollectionShareWhenCollectionFlagOn(): void {
    $voter = $this->createVoter(['access.requireAuthForCollectionShares' => true]);

    $result = $voter->vote($this->token(''), $this->collectionShareView(), [ShareAccess::Unlock]);
    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  #[Test]
  public function itGrantsUnlockToAuthenticatedNonOwnerEvenWhenMediaFlagOn(): void {
    $voter = $this->createVoter(['access.requireAuthForMediaShares' => true]);

    $result = $voter->vote($this->token(self::OTHER_ID), $this->imageShareView(), [ShareAccess::Unlock]);
    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itGrantsUnlockToAuthenticatedNonOwnerEvenWhenCollectionFlagOn(): void {
    $voter = $this->createVoter(['access.requireAuthForCollectionShares' => true]);

    $result = $voter->vote($this->token(self::OTHER_ID), $this->collectionShareView(), [ShareAccess::Unlock]);
    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itSupportsShareAggregateSubject(): void {
    $voter = $this->createVoter(['access.requireAuthForMediaShares' => false]);

    $result = $voter->vote($this->token(''), $this->imageShareAggregate(), [ShareAccess::Unlock]);
    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }
}
