<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\MoveItem;

use Slink\Feed\Application\Service\Arrangement;
use Slink\Feed\Domain\Enum\Side;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Placement;
use Slink\Feed\Domain\ValueObject\Position;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;

final readonly class MoveItemHandler implements CommandHandlerInterface {
  private const float STEP = 1.0;

  public function __construct(
    private FeedRepositoryInterface $feeds,
    private ItemRepositoryInterface $items,
    private Arrangement $arrangement,
  ) {
  }

  public function __invoke(MoveItemCommand $command, string $userId): void {
    $placement = Placement::of($command->getBefore(), $command->getAfter(), $command->getTargetId());
    $feed = $this->feeds->oneById($command->getFeedId());
    $collection = $this->arrangement->open($feed);
    $moved = $this->items->findById($collection->getUuid(), $command->getItemId());

    if ($moved === null || !$moved->isIn($feed)) {
      throw new NotFoundException();
    }

    $target = $this->target($moved, $placement);
    $anchor = $this->anchor($moved, $target, $placement);

    $this->arrangement->write($collection, function () use ($moved, $target, $anchor, $placement): void {
      $moved->move($target, $this->position($moved, $anchor, $placement->side));
    });
  }

  private function target(Item $moved, Placement $placement): Feed {
    if ($placement->feedId === null) {
      return $moved->getFeed();
    }

    $target = $this->feeds->oneById($placement->feedId);
    $moved->ensureFits($target);

    return $target;
  }

  private function anchor(Item $moved, Feed $target, Placement $placement): ?Item {
    $anchorId = $placement->anchorOf($moved);

    if ($anchorId === null) {
      return null;
    }

    $anchor = $this->items->findById($moved->getRoot()->getUuid(), $anchorId) ?? throw new NotFoundException();
    $anchor->ensureAnchors($target, $placement->side);

    return $anchor;
  }

  private function position(Item $moved, ?Item $anchor, Side $side): Position {
    if ($anchor === null) {
      return $moved->getPosition();
    }

    $neighbour = $this->items->findNeighbour($anchor, $moved, $side);

    if ($neighbour === null) {
      return $anchor->getPosition()->beside($side, self::STEP);
    }

    $position = $anchor->getPosition()->between($neighbour->getPosition());

    if ($position !== null) {
      return $position;
    }

    $this->items->renumber($anchor, $moved);

    return $anchor->getPosition()->beside($side, self::STEP / 2);
  }
}
