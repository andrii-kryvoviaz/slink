<?php

declare(strict_types=1);

namespace Slink\Resource\Infrastructure\Security\Voter;

use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\HasResource;
use Slink\User\Domain\Enum\UserRole;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ModeratorVoter extends Voter {
  public function __construct(
    private readonly AccessDecisionManagerInterface $decisions,
  ) {
  }

  /**
   * @param mixed $attribute
   */
  protected function supports(mixed $attribute, mixed $subject): bool {
    return $attribute === ResourceAccess::Moderate && $subject instanceof HasResource;
  }

  /**
   * @param mixed $attribute
   */
  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    return $this->decisions->decide($token, [UserRole::Admin->value]);
  }
}
