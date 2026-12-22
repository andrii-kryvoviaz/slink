<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain\ValueObject\OAuth;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\User\Domain\ValueObject\OAuth\TokenClaims;

final class TokenClaimsTest extends TestCase {

  /**
   * @return iterable<string, array{array<string, mixed>, bool}>
   */
  public static function provideEmailVerifiedClaims(): iterable {
    yield 'true' => [['email_verified' => true], true];
    yield 'string true' => [['email_verified' => 'true'], true];
    yield 'false' => [['email_verified' => false], false];
    yield 'string false' => [['email_verified' => 'false'], false];
    yield 'null' => [['email_verified' => null], false];
    yield 'missing' => [[], false];
    yield 'zero' => [['email_verified' => 0], false];
    yield 'one' => [['email_verified' => 1], false];
    yield 'string one' => [['email_verified' => '1'], false];
    yield 'empty string' => [['email_verified' => ''], false];
  }

  /**
   * @param array<string, mixed> $payload
   */
  #[Test]
  #[DataProvider('provideEmailVerifiedClaims')]
  public function itAcceptsOnlyAnExplicitlyVerifiedEmail(array $payload, bool $verified): void {
    $this->assertSame($verified, TokenClaims::fromPayload($payload)->isEmailVerified());
  }

  #[Test]
  #[Group('sc-1129')]
  public function itExposesPreferredUsernameClaim(): void {
    $claims = TokenClaims::fromPayload(['name' => 'Andrii Kryvoviaz', 'preferred_username' => 'andy']);

    $this->assertSame('andy', $claims->getPreferredUsername());
  }

  #[Test]
  #[Group('sc-1129')]
  public function itReturnsNullPreferredUsernameWhenClaimIsMissing(): void {
    $claims = TokenClaims::fromPayload(['name' => 'Andrii Kryvoviaz']);

    $this->assertNull($claims->getPreferredUsername());
  }

  #[Test]
  #[Group('sc-1129')]
  public function itReturnsNullPreferredUsernameWhenClaimIsNotAString(): void {
    $claims = TokenClaims::fromPayload(['name' => 'Andrii Kryvoviaz', 'preferred_username' => 12345]);

    $this->assertNull($claims->getPreferredUsername());
  }

  #[Test]
  #[Group('sc-1129')]
  public function itReturnsNullDisplayNameWhenNameIsMissingAndPreferredUsernameIsNotAString(): void {
    $claims = TokenClaims::fromPayload(['preferred_username' => 12345]);

    $this->assertNull($claims->getDisplayName());
  }

  #[Test]
  #[Group('sc-1129')]
  public function itKeepsDisplayNameFromNameWhenPreferredUsernameIsPresent(): void {
    $claims = TokenClaims::fromPayload(['name' => 'Andrii Kryvoviaz', 'preferred_username' => 'andy']);

    $this->assertSame('Andrii Kryvoviaz', $claims->getDisplayName()?->toString());
  }
}
