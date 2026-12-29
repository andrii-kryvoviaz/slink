<?php

declare(strict_types=1);

namespace Slink\Share\Domain\ValueObject;

use Slink\Shared\Domain\ValueObject\AbstractValueObject;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class ShareContext extends AbstractValueObject {
  public function __construct(
    private ?string $shortCode = null,
    private ?ID $shortUrlId = null,
  ) {
  }

  public function withShortUrl(ID $shortUrlId, string $shortCode): self {
    return new self($shortCode, $shortUrlId);
  }

  public function hasShortUrl(): bool {
    return $this->shortCode !== null && $this->shortUrlId !== null;
  }

  public function getShortCode(): ?string {
    return $this->shortCode;
  }

  public function getShortUrlId(): ?ID {
    return $this->shortUrlId;
  }

  /**
   * @return array<string, mixed>
   */
  public function toPayload(): array {
    return [
      'shortCode' => $this->shortCode,
      'shortUrlId' => $this->shortUrlId?->toString(),
    ];
  }

  /**
   * @param array<string, mixed> $payload
   */
  public static function fromPayload(array $payload): self {
    return new self(
      $payload['shortCode'] ?? null,
      isset($payload['shortUrlId']) ? ID::fromString($payload['shortUrlId']) : null,
    );
  }
}
