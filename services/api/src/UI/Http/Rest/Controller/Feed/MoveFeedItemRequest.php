<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Feed;

final readonly class MoveFeedItemRequest {
  public function __construct(
    public ?string $before = null,
    public ?string $after = null,
  ) {
  }
}
