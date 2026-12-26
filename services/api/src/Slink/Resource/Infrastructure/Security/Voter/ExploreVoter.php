<?php

declare(strict_types=1);

namespace Slink\Resource\Infrastructure\Security\Voter;

use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ExploreVoter extends Voter {
  private const array TYPES = [ResourceType::Image, ResourceType::Collection];

  public function __construct(
    private readonly VisibilityInterface $visibility,
    private readonly AccessDecisionManagerInterface $decisionManager,
  ) {}

  /**
   * @param mixed $attribute
   */
  protected function supports(mixed $attribute, mixed $subject): bool {
    return \in_array($attribute, [ResourceAccess::View, ResourceAccess::Detail], true)
      && $subject instanceof Resource
      && \in_array($subject->type(), self::TYPES, true);
  }

  /**
   * @param mixed $attribute
   */
  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    if (!$subject instanceof Resource) {
      return false;
    }

    if (!$this->decisionManager->decide($token, [GuestAccessVoter::GUEST_VIEW_ALLOWED], $subject)) {
      return false;
    }

    return $this->visibility->isPublic($subject->id());
  }
}
