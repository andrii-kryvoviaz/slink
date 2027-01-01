<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetPublicContent;

use Slink\Media\Domain\Enum\Rendition;
use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class GetPublicContentQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    public string $mediaId,
    public Rendition $rendition,
    public ?string $extension = null,
  ) {
  }
}
