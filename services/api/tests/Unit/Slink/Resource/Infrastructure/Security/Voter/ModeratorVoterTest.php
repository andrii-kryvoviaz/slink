<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Resource\Infrastructure\Security\Voter;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\Security\Voter\ModeratorVoter;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Tests\Support\AccessSeams;

final class ModeratorVoterTest extends TestCase {
  use AccessSeams;

  #[Test]
  #[TestWith([ResourceType::Image])]
  #[TestWith([ResourceType::Collection])]
  public function anAdminModeratesAnyResource(ResourceType $type): void {
    $resource = self::resourceFor($type, ID::generate());

    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->admin(), $resource, ResourceAccess::Moderate));
  }

  #[Test]
  public function nobodyElseModerates(): void {
    $resource = self::resourceFor(ResourceType::Image, ID::generate());

    foreach ([self::tokenFor(ID::generate()->toString()), self::tokenFor(null)] as $token) {
      self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($token, $resource, ResourceAccess::Moderate));
    }
  }

  #[Test]
  public function anAdminGetsNoOtherAttribute(): void {
    $resource = self::resourceFor(ResourceType::Image, ID::generate());

    foreach (\array_filter(ResourceAccess::cases(), static fn (ResourceAccess $case): bool => $case !== ResourceAccess::Moderate) as $case) {
      self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->admin(), $resource, $case), $case->name);
    }
  }

  #[Test]
  public function itAbstainsForAnotherSubject(): void {
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->admin(), new \stdClass(), ResourceAccess::Moderate));
  }

  private function admin(): TokenInterface {
    return self::tokenFor(ID::generate()->toString(), ['ROLE_USER', 'ROLE_ADMIN']);
  }

  private function vote(TokenInterface $token, object $subject, ResourceAccess $case): int {
    $voter = new ModeratorVoter(new AccessDecisionManager([new RoleVoter()]));

    return $voter->vote($token, $subject, [$case]);
  }
}
