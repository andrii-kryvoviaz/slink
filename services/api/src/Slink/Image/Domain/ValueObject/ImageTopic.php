<?php

declare(strict_types=1);

namespace Slink\Image\Domain\ValueObject;

use Slink\Shared\Domain\Contract\TopicInterface;

final readonly class ImageTopic implements TopicInterface {
  private function __construct(
    private string $value,
  ) {
  }

  public static function feed(): self {
    return new self('public-feed');
  }

  public static function tryFrom(string $value): ?self {
    $feed = self::feed();

    if ((string) $feed !== $value) {
      return null;
    }

    return $feed;
  }

  public function __toString(): string {
    return $this->value;
  }
}
