<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Query\GetFeedItem;

use Slink\Feed\Application\Service\VisibleFeeds;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Representation\Shape\Options;
use Slink\Representation\Shape\Processor;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class GetFeedItemHandler implements QueryHandlerInterface {
  public function __construct(
    private VisibleFeeds $feeds,
    private ItemRepositoryInterface $items,
    private Processor $processor,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  /**
   * @return array<string, mixed>
   * @throws NotFoundException
   * @throws AccessDeniedException
   */
  public function __invoke(GetFeedItemQuery $query, ?string $userId = null): array {
    $feed = $this->feeds->oneById($query->getFeedId());
    $root = $feed->rootFeed();
    $id = $query->getResourceId();
    $options = new Options(
      viewerUserId: $userId,
      collectionId: $root->scope(),
      explore: $this->access->isGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED),
      detailed: true,
    );

    if (!$this->items->shows($feed, $id, $options->audience())) {
      throw new NotFoundException();
    }

    return $this->processor->resources([$id], $options)[$id] ?? throw new NotFoundException();
  }
}
