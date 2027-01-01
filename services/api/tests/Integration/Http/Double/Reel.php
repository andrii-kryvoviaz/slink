<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Media\Domain\ValueObject\Kind;
use Slink\Resource\Domain\Enum\ResourceType;

final readonly class Reel implements Kind {
  public function __construct(private int $duration) {}

  #[\Override]
  public function type(): ResourceType {
    return ResourceType::Video;
  }

  #[\Override]
  public function preview(string $file): string {
    return $file;
  }

  /**
   * @return list<string>
   */
  #[\Override]
  public function files(string $file): array {
    return [$file];
  }

  /**
   * @return array{duration: float}
   */
  #[\Override]
  public function facts(): array {
    return ['duration' => $this->duration];
  }
}
