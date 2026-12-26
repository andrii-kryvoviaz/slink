<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Infrastructure\Security\Voter;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Share\Domain\Enum\ShareAccess;
use Slink\Share\Domain\Share;
use Slink\Share\Infrastructure\Security\Voter\ShareVoter;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class ShareVoterTest extends TestCase {
  private const OWNER_ID = '550e8400-e29b-41d4-a716-446655440000';
  private const OTHER_ID = '660e8400-e29b-41d4-a716-446655440000';
  private const IMAGE_ID = '770e8400-e29b-41d4-a716-446655440000';

  private function createVoter(?string $ownerId): ShareVoter {
    $owner = null;

    if ($ownerId !== null) {
      $owner = $this->createStub(UserView::class);
      $owner->method('getUuid')->willReturn($ownerId);
    }

    $resource = new ResourceView(self::IMAGE_ID, ResourceType::Image, $owner, 0, DateTime::now());

    $resources = $this->createStub(ResourceRepositoryInterface::class);
    $resources->method('findById')->willReturn($resource);

    return new ShareVoter($resources);
  }

  #[Test]
  public function itAbstainsForUnsupportedAttribute(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(self::OWNER_ID), $this->shareAggregate(), ['unknown.attribute']);
    $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
  }

  #[Test]
  public function itAbstainsForUnsupportedSubject(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(self::OWNER_ID), new \stdClass(), [ShareAccess::Edit]);
    $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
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
    $result = $voter->vote($this->token(self::OTHER_ID), $this->shareAggregate(), [ShareAccess::Edit]);
    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  #[Test]
  public function itDeniesEditToAnonymousToken(): void {
    $voter = $this->createVoter(self::OWNER_ID);
    $result = $voter->vote($this->token(''), $this->shareAggregate(), [ShareAccess::Edit]);
    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  #[Test]
  public function itDeniesWhenOwnerCannotBeResolved(): void {
    $voter = $this->createVoter(null);
    $result = $voter->vote($this->token(self::OWNER_ID), $this->shareAggregate(), [ShareAccess::Edit]);
    $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
  }

  private function token(string $userIdentifier): TokenInterface&Stub {
    $token = $this->createStub(TokenInterface::class);
    $token->method('getUserIdentifier')->willReturn($userIdentifier);

    return $token;
  }

  private function shareAggregate(): Share {
    $share = $this->createStub(Share::class);
    $share->method('getResourceId')->willReturn(ID::fromString(self::IMAGE_ID));

    return $share;
  }
}
