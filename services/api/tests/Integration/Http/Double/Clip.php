<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Shareable;

final class Clip implements Shareable {
  #[\Override]
  public function resource(): Resource {
    throw new \LogicException('The clip stands only for a shareable resource class.');
  }
}
