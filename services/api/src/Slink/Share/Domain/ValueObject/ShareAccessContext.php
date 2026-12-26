<?php

declare(strict_types=1);

namespace Slink\Share\Domain\ValueObject;

use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Resource;

final readonly class ShareAccessContext implements HasResource {
  public function __construct(
    private Resource $resource,
    public Variant $variant,
    public ?string $signature,
  ) {
  }

  public function resource(): Resource {
    return $this->resource;
  }
}
