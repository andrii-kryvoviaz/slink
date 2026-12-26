<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\RemoveItems;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class RemoveItemsCommand implements CommandInterface {
  use EnvelopedMessage;

  /**
   * @param list<string> $resourceIds
   */
  public function __construct(
    private string $feedId,
    private array $resourceIds,
  ) {
  }

  public function getFeedId(): string {
    return $this->feedId;
  }

  /**
   * @return list<string>
   */
  public function getResourceIds(): array {
    return $this->resourceIds;
  }
}
