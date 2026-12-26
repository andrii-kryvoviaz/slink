<?php

declare(strict_types=1);

namespace Slink\Share\Infrastructure\Security\Voter;

use Slink\Share\Application\Service\ShareableOwnerResolver;
use Slink\Share\Domain\Enum\ShareAccess;
use Slink\Share\Domain\Share;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ShareVoter extends Voter {
  public function __construct(
    private readonly ShareableOwnerResolver $ownerResolver,
  ) {}

  protected function supports(mixed $attribute, mixed $subject): bool {
    if ($attribute !== ShareAccess::Edit && $attribute !== ShareAccess::Create) {
      return false;
    }

    return $subject instanceof ShareView || $subject instanceof Share || $subject instanceof ID;
  }

  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    return $this->isOwner($subject, $token);
  }

  private function isOwner(ShareView|Share|ID $subject, TokenInterface $token): bool {
    $ownerId = $this->ownerResolver->resolveOwnerId($this->resourceIdOf($subject));

    if ($ownerId === null) {
      return false;
    }

    $userIdentifier = $token->getUserIdentifier();

    if ($userIdentifier === '') {
      return false;
    }

    return ID::fromString($ownerId)->equals(ID::fromString($userIdentifier));
  }

  private function resourceIdOf(ShareView|Share|ID $subject): ID {
    if ($subject instanceof ID) {
      return $subject;
    }

    if ($subject instanceof ShareView) {
      return ID::fromString($subject->getResourceId());
    }

    return $subject->getResourceId();
  }
}
