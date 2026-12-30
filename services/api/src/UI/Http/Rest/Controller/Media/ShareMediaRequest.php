<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Media;

final readonly class ShareMediaRequest {
  public function __construct(
    public ?string $format = null,
  ) {
  }
}
