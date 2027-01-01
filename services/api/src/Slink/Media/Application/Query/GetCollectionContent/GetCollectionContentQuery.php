<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetCollectionContent;

use Slink\Collection\Domain\ValueObject\ItemAccessContext;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class GetCollectionContentQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    public string $collectionId,
    public string $itemId,
    public ?string $extension = null,
  ) {
  }

  public function toAccessContext(MediaView $media): ItemAccessContext {
    return new ItemAccessContext($media->resource(), ID::fromString($this->collectionId));
  }
}
