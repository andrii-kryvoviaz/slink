<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Resource\Domain\Enum\ResourceType;

final readonly class Video implements Kind {
  public function __construct(
    private Dimensions $dimensions,
    private float $duration,
    private Poster $poster,
  ) {
  }

  public function type(): ResourceType {
    return ResourceType::Video;
  }

  public function preview(string $file): string {
    return pathinfo($file, PATHINFO_FILENAME) . '.' . ImageFormat::WebP->value;
  }

  public function files(string $file): array {
    return [$file, $this->preview($file)];
  }

  public function dimensions(): Dimensions {
    return $this->dimensions;
  }

  public function duration(): float {
    return $this->duration;
  }

  public function poster(): Poster {
    return $this->poster;
  }

  public function hasPoster(): bool {
    return $this->poster === Poster::Ready;
  }

  public function withPoster(Poster $poster): self {
    return new self($this->dimensions, $this->duration, $poster);
  }

  public function facts(): array {
    return [
      'width' => $this->dimensions->getWidth(),
      'height' => $this->dimensions->getHeight(),
      'duration' => $this->duration,
      'poster' => $this->poster->value,
    ];
  }
}
