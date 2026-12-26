<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\Security\Voter;

use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Application\Security\Viewer;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class CollectionFeedVoter extends Voter {
  public function __construct(
    private readonly ResourceRepositoryInterface $resources,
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
    if (!$subject instanceof FeedAccessContext) {
      return false;
    }

    $root = $subject->feed->rootFeed();

    if ($root->getType() !== FeedType::Collection) {
      return false;
    }

    $viewer = Viewer::fromToken($token);

    if ($attribute === FeedAccess::Add && $subject->resource !== null && !$viewer->owns($subject->resource)) {
      return false;
    }

    return $viewer->owns($this->resources->findById($root->getUuid()));
  }
}
