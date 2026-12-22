<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetPublicImageThumbnail;

use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class GetPublicImageThumbnailQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    public string $imageId,
  ) {
  }
}
