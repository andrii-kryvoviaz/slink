<?php

declare(strict_types=1);

namespace Slink\Share\Application\Query\FindShareByShareable;

use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class FindShareByShareableQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    private string $shareableId,
  ) {
  }

  public function getShareableId(): string {
    return $this->shareableId;
  }
}
