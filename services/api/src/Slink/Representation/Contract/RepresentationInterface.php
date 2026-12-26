<?php

declare(strict_types=1);

namespace Slink\Representation\Contract;

interface RepresentationInterface {
  public function getType(): string;
}
