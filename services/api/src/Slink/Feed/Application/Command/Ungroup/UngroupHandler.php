<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\Ungroup;

use Slink\Feed\Application\Service\Arrangement;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;

final readonly class UngroupHandler implements CommandHandlerInterface {
  public function __construct(
    private FeedRepositoryInterface $feeds,
    private ItemRepositoryInterface $items,
    private Arrangement $arrangement,
  ) {
  }

  public function __invoke(UngroupCommand $command, string $userId): void {
    $group = $this->feeds->oneById($command->getGroupId());
    $collection = $this->arrangement->open($group);
    $item = $this->items->findByGroup($group->getUuid()) ?? throw new NotFoundException();

    $this->arrangement->write($collection, function () use ($group, $item): void {
      $this->items->reassign($group->getUuid(), $item->getFeed()->getUuid());
      $this->items->remove($item);
      $this->feeds->remove($group);
    });
  }
}
