<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetCollectionScopedImageContent;

use Slink\Collection\Domain\ValueObject\ItemAccessContext;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class GetCollectionScopedImageContentQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    public string $collectionId,
    public string $itemId,
  ) {
  }

  public function toAccessContext(MediaView $imageView): ItemAccessContext {
    return new ItemAccessContext($imageView->resource(), ID::fromString($this->collectionId));
  }
}
