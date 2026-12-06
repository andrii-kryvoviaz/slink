<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Security\Voter;

use Slink\Image\Domain\ValueObject\ImageTopic;
use Slink\Shared\Domain\Enum\TopicAccess;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ImageTopicVoter extends Voter {
  public function __construct(
    private readonly AuthorizationCheckerInterface $access,
  ) {}

  /**
   * @param mixed $attribute
   */
  protected function supports(mixed $attribute, mixed $subject): bool {
    return $attribute === TopicAccess::Subscribe->value && $subject instanceof ImageTopic;
  }

  /**
   * @param mixed $attribute
   */
  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    if (!$subject instanceof ImageTopic) {
      return false;
    }

    return $this->access->isGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED);
  }
}
