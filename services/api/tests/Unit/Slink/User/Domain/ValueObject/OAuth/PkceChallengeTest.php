<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain\ValueObject\OAuth;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\User\Domain\ValueObject\OAuth\PkceChallenge;
use Slink\User\Domain\ValueObject\OAuth\PkceVerifier;

final class PkceChallengeTest extends TestCase {
  private const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
  private const string CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

  #[Test]
  public function itDerivesTheRfc7636AppendixBChallenge(): void {
    $challenge = PkceChallenge::fromVerifier(PkceVerifier::fromString(self::VERIFIER));

    $this->assertSame(self::CHALLENGE, $challenge->toString());
  }

  #[Test]
  public function itMatchesTheVerifierItWasDerivedFrom(): void {
    $challenge = PkceChallenge::fromString(self::CHALLENGE);

    $this->assertTrue($challenge->matches(PkceVerifier::fromString(self::VERIFIER)));
  }

  #[Test]
  public function itDoesNotMatchAnotherVerifier(): void {
    $challenge = PkceChallenge::fromString(self::CHALLENGE);

    $this->assertFalse($challenge->matches(PkceVerifier::generate()));
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function malformed(): iterable {
    yield 'empty' => [''];
    yield 'padded' => [self::CHALLENGE . '='];
    yield 'short' => [substr(self::CHALLENGE, 0, 42)];
    yield 'standard base64' => ['E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw+cM'];
    yield 'trailing newline' => [self::CHALLENGE . "\n"];
  }

  #[Test]
  #[DataProvider('malformed')]
  public function itRejectsMalformedChallenge(string $value): void {
    $this->expectException(InvalidValueObjectException::class);

    PkceChallenge::fromString($value);
  }
}
