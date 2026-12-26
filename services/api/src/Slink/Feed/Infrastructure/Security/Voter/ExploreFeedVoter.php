<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\Security\Voter;

use Slink\Feed\Domain\Enum\Admission;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Policy\ExplorePolicy;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Resource;
use Slink\Shared\Application\Security\Viewer;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Slink\User\Domain\Enum\UserRole;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ExploreFeedVoter extends Voter {
  public function __construct(
    private readonly ExplorePolicy $explore,
    private readonly AccessDecisionManagerInterface $decisions,
  ) {
  }

  /**
   * @param mixed $attribute
   */
  protected function supports(mixed $attribute, mixed $subject): bool {
    return $attribute instanceof FeedAccess && $subject instanceof FeedAccessContext;
  }

  /**
   * @param mixed $attribute
   */
  protected function voteOnAttribute(mixed $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool {
    if (!$subject instanceof FeedAccessContext || $subject->feed->rootFeed()->getType() !== FeedType::Explore) {
      return false;
    }

    if ($attribute === FeedAccess::View) {
      return $this->decisions->decide($token, [GuestAccessVoter::GUEST_VIEW_ALLOWED]);
    }

    $viewer = Viewer::fromToken($token);

    if ($viewer->isAnonymous() || $attribute === FeedAccess::Arrange) {
      return false;
    }

    if ($subject->resource === null) {
      return true;
    }

    if ($attribute === FeedAccess::Add) {
      return $viewer->owns($subject->resource);
    }

    return $this->decisions->decide($token, [UserRole::Admin->value])
      || $this->withdrawable($viewer, $subject->resource);
  }

  private function withdrawable(Viewer $viewer, Resource $resource): bool {
    if (!$viewer->owns($resource)) {
      return false;
    }

    return $resource->type() === ResourceType::Collection || $this->explore->admission() === Admission::Manual;
  }
}
