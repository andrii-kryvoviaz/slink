<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\ChunkedUpload;

final readonly class CompletionResult {
  public function __construct(
    public string $mediaId,
    public bool $created,
  ) {
  }
}
