<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\AddMediaViewCount;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class AddMediaViewCountCommand implements CommandInterface {
  use EnvelopedMessage;

  public function __construct(private string $id) {
  }
  
  public function getId(): string {
    return $this->id;
  }
}