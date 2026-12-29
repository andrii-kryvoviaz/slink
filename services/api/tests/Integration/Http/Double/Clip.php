<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Shareable;

final readonly class Clip implements Shareable {
  public function __construct(private Resource $resource) {}

  #[\Override]
  public function resource(): Resource {
    return $this->resource;
  }
}
