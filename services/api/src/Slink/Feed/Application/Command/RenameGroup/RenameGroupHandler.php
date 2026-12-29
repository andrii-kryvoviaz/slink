<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\RenameGroup;

use Slink\Feed\Application\Service\Arrangement;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Name;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;

final readonly class RenameGroupHandler implements CommandHandlerInterface {
  public function __construct(
    private FeedRepositoryInterface $feeds,
    private Arrangement $arrangement,
  ) {
  }

  public function __invoke(RenameGroupCommand $command, string $userId): void {
    $group = $this->feeds->oneById($command->getGroupId());
    $collection = $this->arrangement->open($group);

    if ($group->getType() !== FeedType::Group) {
      throw new NotFoundException();
    }

    $name = Name::fromString($command->getName());

    $this->arrangement->write($collection, static function () use ($group, $name): void {
      $group->rename($name);
    });
  }
}
