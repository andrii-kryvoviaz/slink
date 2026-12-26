<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\CreateGroup;

use Slink\Feed\Application\Service\Arrangement;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Name;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Repository\UserRepositoryInterface;

final readonly class CreateGroupHandler implements CommandHandlerInterface {
  public function __construct(
    private FeedRepositoryInterface $feeds,
    private ItemRepositoryInterface $items,
    private UserRepositoryInterface $users,
    private Arrangement $arrangement,
  ) {
  }

  public function __invoke(CreateGroupCommand $command, string $userId): string {
    $itemIds = array_values(array_unique($command->getItemIds()));

    $feed = $this->feeds->oneById($command->getFeedId());
    $collection = $this->arrangement->open($feed);
    $group = Feed::group(ID::generate()->toString(), Name::fromString($command->getName()), $feed);
    $members = $this->items->findMembers($feed->getUuid(), $itemIds);
    $this->assertComplete(count($members), $itemIds);

    $this->feeds->add($group);
    $this->items->add(Item::ofGroup(
      ID::ordered()->toString(),
      $group,
      $this->users->one(ID::fromString($userId)),
      $members[0]->getPosition(),
      DateTime::now(),
    ));

    $this->arrangement->write($collection, function () use ($feed, $group, $itemIds): void {
      $this->assertComplete($this->items->reassign($feed->getUuid(), $group->getUuid(), $itemIds), $itemIds);
    });

    return $group->getUuid();
  }

  /**
   * @param list<string> $itemIds
   */
  private function assertComplete(int $count, array $itemIds): void {
    if ($count !== count($itemIds)) {
      throw new InvalidArgumentException('Only images of this feed can be grouped.', 'itemIds');
    }
  }
}
