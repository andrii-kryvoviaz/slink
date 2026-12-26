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
final class OwnerVoterTest extends TestCase {
  use AccessSeams;

  private const string PATH = '/image/test.jpg';
  private const string COLLECTION_ID = '880e8400-e29b-41d4-a716-446655440000';

  #[Test]
  #[TestWith([ResourceType::Image])]
  #[TestWith([ResourceType::Collection])]
  #[TestWith([ResourceType::Video])]
  public function theOwnerIsGrantedEveryAttribute(ResourceType $type): void {
    $ownerId = ID::generate();

    self::assertSame(self::ATTRIBUTES, $this->grantedTo($ownerId, self::resourceFor($type, $ownerId)));
  }

  #[Test]
  public function theOwnerIsGrantedEveryAttributeOfAFileRequest(): void {
    $ownerId = ID::generate();
    $resource = self::resourceFor(ResourceType::Image, $ownerId);

    self::assertSame(self::ATTRIBUTES, $this->grantedTo($ownerId, self::context($resource, targetPath: self::PATH)));
    self::assertSame(self::ATTRIBUTES, $this->grantedTo($ownerId, self::context($resource, collectionId: self::COLLECTION_ID)));
  }

  #[Test]
  public function nobodyElseIsGrantedAnything(): void {
    $resource = self::resourceFor(ResourceType::Image, ID::generate());

    foreach ([ID::generate(), null] as $viewerId) {
      self::assertSame([], $this->grantedTo($viewerId, $resource));
      self::assertSame([], $this->grantedTo($viewerId, self::context($resource, targetPath: self::PATH)));
    }
  }

  #[Test]
  public function aResourceWithoutAnOwnerBelongsToNobody(): void {
    $resource = self::resourceFor(ResourceType::Image, null);

    self::assertSame([], $this->grantedTo(ID::generate(), $resource));
    self::assertSame([], $this->grantedTo(null, $resource));
  }

  #[Test]
  public function itAbstainsForAnUnknownAttributeOrSubject(): void {
    $ownerId = ID::generate();
    $token = self::tokenFor($ownerId->toString());
    $resource = self::resourceFor(ResourceType::Image, $ownerId);

    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter()->vote($token, $resource, ['unknown.attribute']));
    self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter()->vote($token, new \stdClass(), [self::attribute('View')]));
  }

  private function voter(): VoterInterface {
    $class = self::classIn(self::VOTERS['OwnerVoter'], 'OwnerVoter');
    $voter = new $class();
    self::assertInstanceOf(VoterInterface::class, $voter);

    return $voter;
  }

  /**
   * @return list<string>
   */
  private function grantedTo(?ID $viewerId, object $subject): array {
    $token = self::tokenFor($viewerId?->toString());
    $voter = $this->voter();

    return \array_values(\array_filter(
      self::ATTRIBUTES,
      static fn (string $case): bool => $voter->vote($token, $subject, [self::attribute($case)]) === VoterInterface::ACCESS_GRANTED,
    ));
  }
}
