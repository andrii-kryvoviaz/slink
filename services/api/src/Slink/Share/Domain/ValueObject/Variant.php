<?php

declare(strict_types=1);

namespace Slink\Share\Domain\ValueObject;

final readonly class Variant {
  public function __construct(
    public ?int $width = null,
    public ?int $height = null,
    public bool $crop = false,
    public ?string $filter = null,
    public ?string $extension = null,
  ) {}

  /**
   * @return array<string, int|bool|string>
   */
  public function parameters(): array {
    return array_filter(
      [
        'width' => $this->width,
        'height' => $this->height,
        'crop' => $this->crop,
        'filter' => $this->filter,
      ],
      static fn (int|bool|string|null $value): bool => $value !== null && $value !== false,
    );
  }

  public function transforms(): bool {
    return array_filter($this->parameters()) !== [];
  }
}
