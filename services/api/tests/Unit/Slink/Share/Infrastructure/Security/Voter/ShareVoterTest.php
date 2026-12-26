<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Infrastructure\Security\Voter;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Share\Application\Service\ShareableOwnerResolver;
use Slink\Share\Domain\Enum\ShareAccess;
use Slink\Share\Domain\Share;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Share\Infrastructure\Security\Voter\ShareVoter;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class ShareVoterTest extends TestCase {
  private const OWNER_ID = '550e8400-e29b-41d4-a716-446655440000';
  private const OTHER_ID = '660e8400-e29b-41d4-a716-446655440000';
  private const IMAGE_ID = '770e8400-e29b-41d4-a716-446655440000';

  private function createVoter(?string $ownerId): ShareVoter {
    $resource = $this->createStub(ResourceView::class);

    if ($ownerId !== null) {
      $owner = $this->createStub(UserView::class);
      $owner->method('getUuid')->willReturn($ownerId);
      $resource->method('getUser')->willReturn($owner);
    }

    $resources = $this->createStub(ResourceRepositoryInterface::class);
    $resources->method('findById')->willReturn($resource);

    return new ShareVoter(new ShareableOwnerResolver($resources));
  }

  #[Test]
  public function itAbstainsForUnsupportedAttribute(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(self::OWNER_ID), $this->shareView(), ['unknown.attribute']);
    $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
  }

  #[Test]
  public function itAbstainsForUnsupportedSubject(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(self::OWNER_ID), new \stdClass(), [ShareAccess::Edit]);
    $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
  }

  #[Test]
  public function itGrantsEditToOwnerOfShareView(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(self::OWNER_ID), $this->shareView(), [ShareAccess::Edit]);
    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itGrantsEditToOwnerOfAggregate(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(self::OWNER_ID), $this->shareAggregate(), [ShareAccess::Edit]);
    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itDeniesEditToNonOwner(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(self::OTHER_ID), $this->shareView(), [ShareAccess::Edit]);
    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  #[Test]
  public function itDeniesEditToAnonymousToken(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(''), $this->shareView(), [ShareAccess::Edit]);
    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  #[Test]
  public function itDeniesWhenOwnerCannotBeResolved(): void {
    $voter = $this->createVoter(null);
    $result = $voter->vote($this->token(self::OWNER_ID), $this->shareView(), [ShareAccess::Edit]);
    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  #[Test]
  public function itGrantsCreateToOwnerOfResource(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(self::OWNER_ID), ID::fromString(self::IMAGE_ID), [ShareAccess::Create]);
    $this->assertSame(VoterInterface::ACCESS_GRANTED, $result);
  }

  #[Test]
  public function itDeniesCreateToNonOwner(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(self::OTHER_ID), ID::fromString(self::IMAGE_ID), [ShareAccess::Create]);
    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  #[Test]
  public function itDeniesCreateToAnonymousToken(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(''), ID::fromString(self::IMAGE_ID), [ShareAccess::Create]);
    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  private function token(string $userIdentifier): TokenInterface&Stub {
    $token = $this->createStub(TokenInterface::class);
    $token->method('getUserIdentifier')->willReturn($userIdentifier);

    return $token;
  }

  private function shareView(): ShareView&Stub {
    $share = $this->createStub(ShareView::class);
    $share->method('getResourceId')->willReturn(self::IMAGE_ID);

    return $share;
  }

  private function shareAggregate(): Share {
    $share = $this->createStub(Share::class);
    $share->method('getResourceId')->willReturn(ID::fromString(self::IMAGE_ID));

    return $share;
  }
}
