<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Slink\Media\Domain\Exception\UnreadableImageException;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\Scalable;
use Slink\Resource\Domain\Enum\ResourceType;

final readonly class Image implements Kind {
  public function __construct(
    private ?Dimensions $dimensions,
  ) {
  }

  /**
   * @throws UnreadableImageException
   */
  public static function of(Format $format, ?Dimensions $dimensions): self {
    if ($dimensions === null && !$format->is(Scalable::class)) {
      throw new UnreadableImageException();
    }

    return new self($dimensions);
  }

  public function type(): ResourceType {
    return ResourceType::Image;
  }

  public function preview(string $file): string {
    return $file;
  }

  public function files(string $file): array {
    return [$file];
  }

  public function facts(): array {
    return ['width' => $this->dimensions?->getWidth() ?? 0, 'height' => $this->dimensions?->getHeight() ?? 0];
  }
}
