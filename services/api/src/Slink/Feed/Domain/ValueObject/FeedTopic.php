<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\ValueObject;

use Slink\Shared\Domain\Contract\TopicInterface;

final readonly class FeedTopic implements TopicInterface {
  private function __construct(
    private string $value,
  ) {
  }

  public static function explore(): self {
    return new self('feeds/explore');
  }

  public static function tryFrom(string $value): ?self {
    $explore = self::explore();

    if ((string) $explore !== $value) {
      return null;
    }

    return $explore;
  }

  public function __toString(): string {
    return $this->value;
  }
}
