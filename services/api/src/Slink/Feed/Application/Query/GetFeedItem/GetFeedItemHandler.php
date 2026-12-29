<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Query\GetFeedItem;

use Slink\Feed\Application\Service\VisibleFeeds;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Representation\Shape\Processor;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class GetFeedItemHandler implements QueryHandlerInterface {
  public function __construct(
    private VisibleFeeds $feeds,
    private ItemRepositoryInterface $items,
    private Processor $processor,
  ) {
  }

  /**
   * @return array<string, mixed>
   * @throws NotFoundException
   * @throws AccessDeniedException
   */
  public function __invoke(GetFeedItemQuery $query, Audience $audience): array {
    $feed = $this->feeds->oneById($query->getFeedId());
    $root = $feed->rootFeed();
    $id = $query->getResourceId();

    if (!$this->items->shows($feed, $id, $audience)) {
      throw new NotFoundException();
    }

    return $this->processor->item($root, $id, $audience) ?? throw new NotFoundException();
  }
}
