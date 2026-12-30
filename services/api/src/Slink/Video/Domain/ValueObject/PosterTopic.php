<?php

declare(strict_types=1);

namespace Slink\Video\Domain\ValueObject;

use Ramsey\Uuid\Uuid;
use Slink\Shared\Domain\Contract\TopicInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class PosterTopic implements TopicInterface {
  private const string PREFIX = 'posters/';

  private function __construct(
    private ID $mediaId,
  ) {
  }

  public static function fromMediaId(ID $mediaId): self {
    return new self($mediaId);
  }

  public static function tryFrom(string $value): ?self {
    if (!\str_starts_with($value, self::PREFIX)) {
      return null;
    }

    $mediaId = \substr($value, \strlen(self::PREFIX));

    if (!Uuid::isValid($mediaId)) {
      return null;
    }

    return new self(ID::fromString($mediaId));
  }

  public function __toString(): string {
    return self::PREFIX . $this->mediaId;
  }
}
