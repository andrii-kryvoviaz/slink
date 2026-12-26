<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\Ungroup;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class UngroupCommand implements CommandInterface {
  use EnvelopedMessage;

  public function __construct(
    private string $groupId,
  ) {
  }

  public function getGroupId(): string {
    return $this->groupId;
  }
}
