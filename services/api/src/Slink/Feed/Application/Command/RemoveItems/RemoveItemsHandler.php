<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\RemoveItems;

use Slink\Feed\Application\Service\Membership;
use Slink\Feed\Domain\Exception\FeedAccessDeniedException;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;

final readonly class RemoveItemsHandler implements CommandHandlerInterface {
  public function __construct(
    private FeedRepositoryInterface $feeds,
    private Membership $membership,
  ) {
  }

  /**
   * @throws FeedAccessDeniedException
   * @throws NotFoundException
   */
  public function __invoke(RemoveItemsCommand $command): Outcome {
    $feed = $this->feeds->oneById($command->getFeedId());

    return $this->membership->remove($feed, $command->getResourceIds());
  }
}
