<?php

declare(strict_types=1);

namespace Slink\User\Domain\ValueObject\OAuth;

use Slink\Shared\Domain\ValueObject\AbstractValueObject;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\ValueObject\DisplayName;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;

final readonly class OAuthIdentity extends AbstractValueObject {
  public function __construct(
    private OAuthSubject $subject,
    private ?Email $email,
    private DisplayName $displayName,
    private bool $emailVerified,
    private ?string $preferredUsername = null,
  ) {}

  public static function fromTokenClaims(TokenClaims $claims, ProviderSlug $provider): self {
    $sub = $claims->getSubject();
    $email = $claims->getEmail();

    if ($sub === null || $email === null) {
      throw new InvalidCredentialsException();
    }

    return new self(
      OAuthSubject::create($provider, $sub),
      $email,
      $claims->getDisplayName() ?? DisplayName::fromString((string) $email),
      $claims->isEmailVerified(),
      $claims->getPreferredUsername(),
    );
  }

  /**
   * @param array{subject: string, email: ?string, displayName: string, emailVerified: bool, preferredUsername: ?string} $payload
   */
  public static function fromPayload(array $payload): self {
    return new self(
      OAuthSubject::fromKey($payload['subject']),
      Email::fromStringOrNull($payload['email']),
      DisplayName::fromString($payload['displayName']),
      $payload['emailVerified'],
      $payload['preferredUsername'],
    );
  }

  /**
   * @return array{subject: string, email: ?string, displayName: string, emailVerified: bool, preferredUsername: ?string}
   */
  public function toPayload(): array {
    return [
      'subject' => $this->subject->toKey(),
      'email' => $this->email?->toString(),
      'displayName' => $this->displayName->toString(),
      'emailVerified' => $this->emailVerified,
      'preferredUsername' => $this->preferredUsername,
    ];
  }

  public function getSubject(): OAuthSubject {
    return $this->subject;
  }

  public function getEmail(): ?Email {
    return $this->email;
  }

  public function getDisplayName(): DisplayName {
    return $this->displayName;
  }

  public function getPreferredUsername(): ?string {
    return $this->preferredUsername;
  }

  public function isEmailVerified(): bool {
    return $this->emailVerified;
  }
}
