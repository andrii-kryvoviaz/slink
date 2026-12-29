<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\MoveItem;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class MoveItemCommand implements CommandInterface {
  use EnvelopedMessage;

  public function __construct(
    private string $feedId,
    private string $itemId,
    private ?string $before = null,
    private ?string $after = null,
    private ?string $feed = null,
  ) {
  }

  public function getFeedId(): string {
    return $this->feedId;
  }

  public function getItemId(): string {
    return $this->itemId;
  }

  public function getBefore(): ?string {
    return $this->before;
  }

  public function getAfter(): ?string {
    return $this->after;
  }

  public function getTargetId(): ?string {
    return $this->feed;
  }
}
