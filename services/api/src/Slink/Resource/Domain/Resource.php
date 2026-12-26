<?php

declare(strict_types=1);

namespace Slink\Resource\Domain;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\Contract\OwnerAwareInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class Resource implements HasResource, OwnerAwareInterface {
  private function __construct(
    private ID $id,
    private ResourceType $type,
    private ?ID $ownerId,
    private int $views,
    private DateTime $createdAt,
  ) {
  }

  public static function create(ID $id, ResourceType $type, ?ID $ownerId, DateTime $createdAt): self {
    return new self($id, $type, $ownerId, 0, $createdAt);
  }

  public static function fromStored(ID $id, ResourceType $type, ?ID $ownerId, int $views, DateTime $createdAt): self {
    return new self($id, $type, $ownerId, $views, $createdAt);
  }

  public function resource(): self {
    return $this;
  }

  public function id(): ID {
    return $this->id;
  }

  public function type(): ResourceType {
    return $this->type;
  }

  public function ownerId(): ?ID {
    return $this->ownerId;
  }

  public function views(): int {
    return $this->views;
  }

  public function createdAt(): DateTime {
    return $this->createdAt;
  }

  public function isOwnedBy(?ID $userId): bool {
    return $this->ownerId?->equals($userId) ?? false;
  }
}
