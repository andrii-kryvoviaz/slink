<?php

declare(strict_types=1);

namespace Slink\Video\Domain\Exception;

final class UnextractablePosterException extends \RuntimeException {
  public function __construct() {
    parent::__construct('A poster could not be created from this video.');
  }
}
