<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\MoveItem;

use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Exception\FeedAccessDeniedException;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class MoveItemHandler implements CommandHandlerInterface {
  private const float STEP = 1.0;

  public function __construct(
    private CollectionRepositoryInterface $collections,
    private FeedRepositoryInterface $feeds,
    private ItemRepositoryInterface $items,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(MoveItemCommand $command, string $userId): void {
    $above = $command->getBefore() !== null;

    if ($above === ($command->getAfter() !== null)) {
      throw new InvalidArgumentException('Name exactly one item to place the moved item before or after.', 'before');
    }

    $root = $this->feeds->oneById($command->getFeedId())->rootFeed();

    if (!$this->access->isGranted(FeedAccess::Arrange, new FeedAccessContext($root))) {
      throw new FeedAccessDeniedException();
    }

    $moved = $this->items->findById($root->getUuid(), $command->getItemId()) ?? throw new NotFoundException();
    $anchor = $this->items->findById($root->getUuid(), $this->anchorId($command)) ?? throw new NotFoundException();

    if ($moved->getUuid() === $anchor->getUuid()) {
      throw new InvalidArgumentException('An item cannot be placed next to itself.', 'before');
    }

    $position = $this->fittingPosition($anchor, $this->items->findNeighbour($anchor, $moved, $above), $above);

    if ($position === null) {
      $this->renumber($root, $moved, $anchor, $above);
    } else {
      $moved->moveTo($position);
    }

    $this->collections->oneById($root->getUuid())->touch();
  }

  private function anchorId(MoveItemCommand $command): string {
    if ($command->getBefore() !== null) {
      return $command->getBefore();
    }

    return (string) $command->getAfter();
  }

  private function fittingPosition(Item $anchor, ?Item $neighbour, bool $above): ?float {
    if ($neighbour === null) {
      if ($above) {
        return $anchor->getPosition() + self::STEP;
      }

      return $anchor->getPosition() - self::STEP;
    }

    $lower = min($anchor->getPosition(), $neighbour->getPosition());
    $upper = max($anchor->getPosition(), $neighbour->getPosition());
    $position = ($lower + $upper) / 2;

    if ($position > $lower && $position < $upper) {
      return $position;
    }

    return null;
  }

  private function renumber(Feed $root, Item $moved, Item $anchor, bool $above): void {
    $position = 0.0;

    foreach ($this->items->getInPositionOrder($root->getUuid()) as $item) {
      if ($item->getUuid() === $moved->getUuid()) {
        continue;
      }

      if ($item->getUuid() !== $anchor->getUuid()) {
        $item->moveTo(++$position);
        continue;
      }

      if ($above) {
        $anchor->moveTo(++$position);
        $moved->moveTo(++$position);
      } else {
        $moved->moveTo(++$position);
        $anchor->moveTo(++$position);
      }
    }
  }
}
