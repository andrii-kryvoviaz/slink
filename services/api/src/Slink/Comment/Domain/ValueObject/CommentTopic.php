<?php

declare(strict_types=1);

namespace Slink\Comment\Domain\ValueObject;

use Ramsey\Uuid\Uuid;
use Slink\Shared\Domain\Contract\TopicInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class CommentTopic implements TopicInterface {
  private function __construct(
    private ID $resourceId,
  ) {
  }

  public static function fromResourceId(ID $resourceId): self {
    return new self($resourceId);
  }

  public static function tryFrom(string $value): ?self {
    $separator = \strrpos($value, '/');

    if ($separator === false) {
      return null;
    }

    $resourceId = \substr($value, $separator + 1);

    if (!Uuid::isValid($resourceId)) {
      return null;
    }

    $topic = new self(ID::fromString($resourceId));

    if ((string) $topic !== $value) {
      return null;
    }

    return $topic;
  }

  public function getResourceId(): ID {
    return $this->resourceId;
  }

  public function __toString(): string {
    return \sprintf('comments/resource/%s', $this->resourceId);
  }
}
