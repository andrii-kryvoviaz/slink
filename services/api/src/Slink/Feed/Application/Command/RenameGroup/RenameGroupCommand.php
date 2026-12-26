<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Command\RenameGroup;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class RenameGroupCommand implements CommandInterface {
  use EnvelopedMessage;

  public function __construct(
    private string $groupId,
    private string $name = '',
  ) {
  }

  public function getGroupId(): string {
    return $this->groupId;
  }

  public function getName(): string {
    return $this->name;
  }
}
