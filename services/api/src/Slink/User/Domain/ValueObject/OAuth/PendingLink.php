<?php

declare(strict_types=1);

namespace Slink\User\Domain\ValueObject\OAuth;

use Slink\Shared\Domain\ValueObject\AbstractValueObject;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class PendingLink extends AbstractValueObject {
  private const int TTL = 300;
  private const int ATTEMPTS = 5;

  private function __construct(
    private ID $userId,
    private OAuthIdentity $identity,
    private DateTime $expiresAt,
    private int $attempts,
  ) {}

  public static function create(ID $userId, OAuthIdentity $identity): self {
    return new self(
      $userId,
      $identity,
      DateTime::fromTimeStamp(DateTime::now()->getTimestamp() + self::TTL),
      0,
    );
  }

  /**
   * @param array{userId: string, identity: array{subject: string, email: ?string, displayName: string, emailVerified: bool, preferredUsername: ?string}, expiresAt: int, attempts: int} $payload
   */
  public static function fromPayload(array $payload): self {
    return new self(
      ID::fromString($payload['userId']),
      OAuthIdentity::fromPayload($payload['identity']),
      DateTime::fromTimeStamp($payload['expiresAt']),
      $payload['attempts'],
    );
  }

  /**
   * @return array{userId: string, identity: array{subject: string, email: ?string, displayName: string, emailVerified: bool, preferredUsername: ?string}, expiresAt: int, attempts: int}
   */
  public function toPayload(): array {
    return [
      'userId' => $this->userId->toString(),
      'identity' => $this->identity->toPayload(),
      'expiresAt' => $this->expiresAt->getTimestamp(),
      'attempts' => $this->attempts,
    ];
  }

  public function attempt(): self {
    return new self($this->userId, $this->identity, $this->expiresAt, $this->attempts + 1);
  }

  public function isExhausted(): bool {
    return $this->attempts >= self::ATTEMPTS;
  }

  public function isExpired(): bool {
    return $this->expiresAt->isBeforeEquals(DateTime::now());
  }

  public function getUserId(): ID {
    return $this->userId;
  }

  public function getIdentity(): OAuthIdentity {
    return $this->identity;
  }

  public function getExpiresAt(): DateTime {
    return $this->expiresAt;
  }

  public function getAttempts(): int {
    return $this->attempts;
  }
}
