<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Http;

use DateTimeInterface;
use Random\RandomException;
use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\RepresentationInterface;
use Slink\Shared\Domain\Contract\CursorAwareInterface;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Infrastructure\Serializer\SerializerFactory;

final readonly class Item implements CursorAwareInterface {
  public CachePolicy $cachePolicy;

  /**
   * @param string $type
   * @param array<string, mixed>|object|string $resource
   * @param array<string, mixed> $relationships
   */
  private function __construct(
    public string              $type,
    public array|object|string $resource,
    public array               $relationships = [],
    ?CachePolicy               $cachePolicy = null,
    private ?CursorAwareInterface $source = null,
  ) {
    $this->cachePolicy = $cachePolicy ?? CachePolicy::revocable();
  }

  /**
   * @param string $type
   * @param array<string, mixed> $payload
   * @param array<string, mixed> $relations
   * @return self
   */
  public static function fromPayload(string $type, array $payload, array $relations = []): self {
    return new self(
      self::typeFromString($type),
      $payload,
      $relations
    );
  }

  /**
   * @param string $content
   * @param string $mimeType
   * @return self
   */
  public static function fromContent(string $content, string $mimeType, ?CachePolicy $cachePolicy = null): self {
    return new self(
      $mimeType,
      $content,
      cachePolicy: $cachePolicy,
    );
  }

  /**
   * @param object $entity
   * @param array<string, mixed> $extra
   * @param array<string, mixed> $relations
   * @param array<string> $groups
   * @return self
   */
  public static function fromEntity(object $entity, array $extra = [], array $relations = [], array $groups = ['public']): self {
    try {
      /** @var array<string, mixed> $payload */
      $payload = SerializerFactory::create()->normalize($entity, context: ['groups' => $groups]);
    } catch (\Throwable $e) {
      throw new \RuntimeException($e->getMessage());
    }

    return new self(self::type($entity), [...$payload, ...$extra], $relations, source: self::source($entity));
  }

  /**
   * @param array<string, mixed> $relations
   */
  public static function fromRepresentation(RepresentationInterface $representation, ContextInterface $context, array $relations = []): self {
    try {
      /** @var array<string, mixed> $payload */
      $payload = SerializerFactory::create()->normalize($representation, context: ['groups' => $context->getGroups()]);
    } catch (\Throwable $e) {
      throw new \RuntimeException($e->getMessage());
    }

    return new self(self::type($representation), $payload, $relations, source: self::source($representation));
  }

  private static function source(object $model): ?CursorAwareInterface {
    if ($model instanceof CursorAwareInterface) {
      return $model;
    }

    return null;
  }

  /**
   * @param object $model
   * @return string
   */
  private static function type(object $model): string {
    return self::typeFromString($model::class);
  }

  /**
   * @param string $type
   * @return string
   */
  private static function typeFromString(string $type): string {
    $path = \explode('\\', $type);

    return \array_pop($path);
  }

  /**
   * @return string
   * @throws RandomException
   */
  public function getCursorId(): string {
    if ($this->source !== null) {
      return $this->source->getCursorId();
    }

    if (is_array($this->resource)) {
      return $this->resource['id'] ?? random_bytes(16);
    }
    return random_bytes(16);
  }

  /**
   * @return DateTimeInterface
   * @throws DateTimeException
   */
  public function getCursorTimestamp(): DateTimeInterface {
    if ($this->source !== null) {
      return $this->source->getCursorTimestamp();
    }

    if (!is_array($this->resource)) {
      return new DateTime();
    }

    $timestampField = $this->resource['addedAt']
      ?? $this->resource['createdAt']
      ?? $this->resource['attributes']['createdAt']
      ?? null;

    if ($timestampField === null) {
      return new DateTime();
    }

    if ($timestampField instanceof DateTimeInterface) {
      return $timestampField;
    }

    return DateTime::fromUnknown($timestampField);
  }
}