<?php

declare(strict_types=1);

namespace Slink\Resource\Domain;

interface HasResource {
  public function resource(): Resource;
}
