<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\ValueObject;

use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Resource;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class ItemAccessContext implements HasResource {
  public function __construct(
    private Resource $resource,
    public ID $collectionId,
  ) {
  }

  public function resource(): Resource {
    return $this->resource;
  }
}
