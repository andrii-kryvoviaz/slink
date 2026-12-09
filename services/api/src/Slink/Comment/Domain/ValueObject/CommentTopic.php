<?php

declare(strict_types=1);

namespace Slink\Comment\Domain\ValueObject;

use Ramsey\Uuid\Uuid;
use Slink\Shared\Domain\Contract\TopicInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class CommentTopic implements TopicInterface {
  private function __construct(
    private ID $imageId,
  ) {
  }

  public static function fromImageId(ID $imageId): self {
    return new self($imageId);
  }

  public static function tryFrom(string $value): ?self {
    $separator = \strrpos($value, '/');

    if ($separator === false) {
      return null;
    }

    $imageId = \substr($value, $separator + 1);

    if (!Uuid::isValid($imageId)) {
      return null;
    }

    $topic = new self(ID::fromString($imageId));

    if ((string) $topic !== $value) {
      return null;
    }

    return $topic;
  }

  public function getImageId(): ID {
    return $this->imageId;
  }

  public function __toString(): string {
    return \sprintf('comments/image/%s', $this->imageId);
  }
}
