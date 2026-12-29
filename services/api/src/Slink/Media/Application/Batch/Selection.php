<?php

declare(strict_types=1);

namespace Slink\Media\Application\Batch;

use Attribute;
use Symfony\Component\Validator\Constraints as Assert;

#[Attribute(Attribute::TARGET_PROPERTY)]
final class Selection extends Assert\Compound {
  private const int LIMIT = 1000;

  /**
   * @param array<string, mixed> $options
   */
  protected function getConstraints(array $options): array {
    return [
      new Assert\Count(min: 1, max: self::LIMIT),
      new Assert\All([new Assert\NotBlank(), new Assert\Uuid()]),
    ];
  }
}
