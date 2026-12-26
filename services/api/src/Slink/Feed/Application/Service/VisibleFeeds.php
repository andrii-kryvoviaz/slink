<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Service;

use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class VisibleFeeds {
  public function __construct(
    private FeedRepositoryInterface $feeds,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  /**
   * @throws NotFoundException
   * @throws AccessDeniedException
   */
  public function oneById(string $id): Feed {
    $feed = $this->feeds->oneById($id);

    if ($this->access->isGranted(FeedAccess::View, new FeedAccessContext($feed->rootFeed()))) {
      return $feed;
    }

    if ($feed->rootFeed()->getType() === FeedType::Explore) {
      throw new AccessDeniedException();
    }

    throw new NotFoundException();
  }
}
