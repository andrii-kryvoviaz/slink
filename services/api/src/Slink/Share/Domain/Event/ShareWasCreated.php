<?php

declare(strict_types=1);

namespace Slink\Share\Domain\Event;

use EventSauce\EventSourcing\Serialization\SerializablePayload;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\ValueObject\ShareContext;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class ShareWasCreated implements SerializablePayload {
  public function __construct(
    public ID $id,
    public ID $resourceId,
    public ResourceType $resourceType,
    public TargetPath $targetPath,
    public DateTime $createdAt,
    public ShareContext $context,
    public bool $isPublished = false,
  ) {
  }

  /**
   * @return array<string, mixed>
   */
  public function toPayload(): array {
    return [
      'uuid' => $this->id->toString(),
      'shareable' => [
        'shareableId' => $this->resourceId->toString(),
        'shareableType' => $this->resourceType->value,
      ],
      'targetUrl' => $this->targetPath->toString(),
      'createdAt' => $this->createdAt->toString(),
      'context' => $this->context->toPayload(),
      'isPublished' => $this->isPublished,
    ];
  }

  /**
   * @param array<string, mixed> $payload
   */
  public static function fromPayload(array $payload): static {
    if (isset($payload['image'])) {
      $resourceId = ID::fromString($payload['image']);
      $resourceType = ResourceType::Image;
    } else {
      $resourceId = ID::fromString($payload['shareable']['shareableId']);
      $resourceType = ResourceType::from($payload['shareable']['shareableType']);
    }

    return new self(
      ID::fromString($payload['uuid']),
      $resourceId,
      $resourceType,
      TargetPath::fromString($payload['targetUrl']),
      DateTime::fromString($payload['createdAt']),
      ShareContext::fromPayload($payload['context'] ?? []),
      $payload['isPublished'] ?? false,
    );
  }
}
