<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Media;

use Slink\Share\Domain\ValueObject\Variant;

final readonly class ShareMediaRequest {
  public function __construct(
    public ?int $width = null,
    public ?int $height = null,
    public bool $crop = false,
    public ?string $format = null,
    public ?string $filter = null,
  ) {
  }

  public function variant(): Variant {
    return new Variant($this->width, $this->height, $this->crop, $this->filter, $this->format);
  }
}
