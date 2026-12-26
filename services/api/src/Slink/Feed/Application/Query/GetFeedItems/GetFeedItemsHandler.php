<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Query\GetFeedItems;

use Slink\Feed\Application\Service\VisibleFeeds;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item as FeedItem;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Feed\Domain\ValueObject\FeedItemFilter;
use Slink\Feed\Domain\ValueObject\ItemCursor;
use Slink\Representation\Shape\Options;
use Slink\Representation\Shape\Processor;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class GetFeedItemsHandler implements QueryHandlerInterface {
  public function __construct(
    private VisibleFeeds $feeds,
    private ItemRepositoryInterface $items,
    private Processor $processor,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  /**
   * @throws NotFoundException
   * @throws AccessDeniedException
   */
  public function __invoke(GetFeedItemsQuery $query, ?string $userId = null): Collection {
    $feed = $this->feeds->oneById($query->getFeedId());
    $root = $feed->rootFeed();
    $type = $root->getType();
    $options = new Options(
      viewerUserId: $userId,
      collectionId: $root->scope(),
      explore: $this->access->isGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED),
    );
    $filter = new FeedItemFilter(
      types: array_map(static fn (string $value): ResourceType => ResourceType::from($value), $query->getType()),
      searchTerm: $query->getSearchTerm(),
      searchBy: $query->getSearchBy(),
      audience: $this->audienceOf($root, $options),
    );
    $rows = $this->items->getFeedPage($feed, $filter, $query->getLimit(), ItemCursor::decode($query->getCursor(), $type));
    $page = array_slice($rows, 0, $query->getLimit());

    return new Collection(
      page: null,
      limit: $query->getLimit(),
      total: $this->items->countFeed($feed, $filter),
      data: array_map(
        static fn (array $row): Item => Item::fromPayload('FeedItem', $row),
        $this->processor->feed($page, $options),
      ),
      nextCursor: $this->nextCursor($rows, $query->getLimit(), $type),
    );
  }

  /**
   * @param list<FeedItem> $rows
   */
  private function nextCursor(array $rows, int $limit, FeedType $type): ?string {
    if (count($rows) <= $limit) {
      return null;
    }

    return ItemCursor::fromItem($rows[$limit - 1], $type)->encode();
  }

  private function audienceOf(Feed $root, Options $options): ?Audience {
    if ($root->getType() === FeedType::Explore) {
      return null;
    }

    return $options->audience();
  }
}
