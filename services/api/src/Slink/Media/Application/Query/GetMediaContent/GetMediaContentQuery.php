<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetMediaContent;

use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;
use Symfony\Component\Serializer\Attribute\Ignore;

final readonly class GetMediaContentQuery implements QueryInterface {
  use EnvelopedMessage;

  /**
   * @param array<int|string, mixed> $parameters
   */
  public function __construct(
    private ?string $format = null,
    private ?string $s = null,
    private ?string $mediaId = null,
    private ?string $userId = null,
    #[Ignore]
    private array $parameters = [],
  ) {
  }

  public function getFormat(): ?string {
    return $this->format;
  }

  /**
   * @return array<int|string, mixed>
   */
  public function getParameters(): array {
    return $this->parameters;
  }

  public function getTransformSignature(): ?string {
    return $this->s;
  }

  public function getMediaId(): ?string {
    return $this->mediaId;
  }

  public function getUserId(): ?string {
    return $this->userId;
  }

  public function withMediaId(string $mediaId): self {
    return clone($this, ['mediaId' => $mediaId]);
  }

  public function withFormat(?string $format): self {
    return clone($this, ['format' => $format]);
  }

  public function withUserId(?string $userId): self {
    return clone($this, ['userId' => $userId]);
  }

  /**
   * @param array<int|string, mixed> $parameters
   */
  public function withParameters(array $parameters): self {
    return clone($this, ['parameters' => $parameters]);
  }
}
