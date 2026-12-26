<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\CalculateMediaHash;

use Slink\Shared\Application\Command\CommandInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class CalculateMediaHashCommand implements CommandInterface {
  use EnvelopedMessage;

  public function __construct(
    private ID $mediaId
  ) {
  }

  public function getMediaId(): ID {
    return $this->mediaId;
  }
}
