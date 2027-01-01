<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Security\Voter;

use Slink\Shared\Domain\Enum\TopicAccess;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Slink\Video\Domain\ValueObject\PosterTopic;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class PosterTopicVoter extends Voter {
  private const array GATES = [
    GuestAccessVoter::GUEST_VIEW_ALLOWED,
    GuestAccessVoter::GUEST_MEDIA_SHARE_ALLOWED,
    GuestAccessVoter::GUEST_COLLECTION_SHARE_ALLOWED,
  ];

  public function __construct(
    private readonly AuthorizationCheckerInterface $access,
  ) {
  }

  /**
   * @param mixed $attribute
   */
  protected function supports(mixed $attribute, mixed $subject): bool {
    return $attribute === TopicAccess::Subscribe->value && $subject instanceof PosterTopic;
  }

  /**
   * @param mixed $attribute
   */
  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    return \array_any(self::GATES, fn (string $gate): bool => $this->access->isGranted($gate));
  }
}
