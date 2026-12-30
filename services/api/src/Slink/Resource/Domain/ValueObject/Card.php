<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\ValueObject;

final readonly class Card {
  public function __construct(
    public string $title,
    public ?string $cover,
    public string $link,
    public ?string $preview = null,
    public ?string $format = null,
    public ?int $width = null,
    public ?int $height = null,
    public ?string $poster = null,
  ) {
  }
}
