<?php

declare(strict_types=1);

namespace Slink\Resource\Infrastructure\Security\Voter;

use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\HasResource;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class OwnerVoter extends Voter {
  /**
   * @param mixed $attribute
   */
  protected function supports(mixed $attribute, mixed $subject): bool {
    return $attribute instanceof ResourceAccess && $subject instanceof HasResource;
  }

  /**
   * @param mixed $attribute
   */
  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    return $subject instanceof HasResource && $subject->resource()->isOwnedBy(ID::fromUnknown($token->getUserIdentifier()));
  }
}
