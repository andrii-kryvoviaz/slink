<?php

declare(strict_types=1);

namespace Slink\Share\Domain\ValueObject;

use Slink\Shared\Domain\Exception\InvalidArgumentException;

final readonly class Variant {
  /**
   * @param array<string, int|bool|string> $parameters
   */
  public function __construct(
    public ?string $extension = null,
    public array $parameters = [],
  ) {
    if ($extension !== null && preg_match('/^[A-Za-z0-9]*$/D', $extension) !== 1) {
      throw new InvalidArgumentException('Format must contain only letters and digits.', 'format');
    }
  }

  public function withExtension(string $extension): self {
    return clone($this, ['extension' => $extension]);
  }

  /**
   * @phpstan-assert-if-true !null $this->extension
   */
  public function converts(): bool {
    return !in_array($this->extension, [null, '', 'original'], true);
  }

  public function transforms(): bool {
    return array_filter($this->parameters) !== [];
  }
}
