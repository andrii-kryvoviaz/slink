<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Resource\Infrastructure\Security\Voter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Tests\Support\AccessSeams;

#[Group('sc-1217')]
final class UnownedVoterTest extends TestCase {
  use AccessSeams;

  private const string VIEWER_ID = '660e8400-e29b-41d4-a716-446655440000';

  #[Test]
  #[TestWith([self::VIEWER_ID])]
  #[TestWith([null])]
  public function anyoneTagsAResourceWithoutAnOwner(?string $viewerId): void {
    $resource = self::resourceFor(ResourceType::Image, null);

    self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($viewerId, $resource, self::attribute('Tag')));
  }

  #[Test]
  #[TestWith([self::VIEWER_ID])]
  #[TestWith([null])]
  public function theMissingOwnerOpensNothingButTagging(?string $viewerId): void {
    $resource = self::resourceFor(ResourceType::Image, null);

    foreach (['View', 'Detail', 'Original', 'Edit', 'Delete', 'ManageItems'] as $case) {
      self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($viewerId, $resource, self::attribute($case)), $case);
    }
  }

  #[Test]
  #[TestWith([self::VIEWER_ID])]
  #[TestWith([null])]
  public function anOwnedResourceIsNotOpenedForTagging(?string $viewerId): void {
    $resource = self::resourceFor(ResourceType::Image, ID::generate());

    self::assertNotSame(VoterInterface::ACCESS_GRANTED, $this->vote($viewerId, $resource, self::attribute('Tag')));
  }

  #[Test]
  public function itAbstainsForAnUnsupportedSubject(): void {
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote(self::VIEWER_ID, new \stdClass(), self::attribute('Tag')));
  }

  private function vote(?string $viewerId, object $subject, mixed $attribute): int {
    $class = self::classIn(self::VOTERS['UnownedVoter'], 'UnownedVoter');
    $voter = new $class();
    self::assertInstanceOf(VoterInterface::class, $voter);

    return $voter->vote(self::tokenFor($viewerId), $subject, [$attribute]);
  }
}
