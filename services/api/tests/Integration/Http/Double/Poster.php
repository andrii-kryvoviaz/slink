<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Media\Domain\ValueObject\Kind;
use Slink\Resource\Domain\Enum\ResourceType;

final readonly class Poster implements Kind {
  public function __construct(private Kind $kind) {}

  #[\Override]
  public function type(): ResourceType {
    return $this->kind->type();
  }

  #[\Override]
  public function preview(string $file): string {
    return 'poster-' . $file;
  }

  /**
   * @return list<string>
   */
  #[\Override]
  public function files(string $file): array {
    return $this->kind->files($file);
  }

  #[\Override]
  public function facts(): array {
    return $this->kind->facts();
  }
}
