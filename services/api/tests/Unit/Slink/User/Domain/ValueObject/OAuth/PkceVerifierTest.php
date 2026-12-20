<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain\ValueObject\OAuth;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\User\Domain\ValueObject\OAuth\PkceVerifier;

final class PkceVerifierTest extends TestCase {

  #[Test]
  public function itAcceptsTheVerifierItGenerates(): void {
    $verifier = PkceVerifier::generate();

    $this->assertSame($verifier->toString(), PkceVerifier::fromString($verifier->toString())->toString());
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function malformed(): iterable {
    yield 'empty' => [''];
    yield 'too short' => [str_repeat('a', 42)];
    yield 'too long' => [str_repeat('a', 129)];
    yield 'reserved character' => [str_repeat('a', 42) . '/'];
    yield 'trailing newline' => [str_repeat('a', 43) . "\n"];
  }

  #[Test]
  #[DataProvider('malformed')]
  public function itRejectsMalformedVerifier(string $value): void {
    $this->expectException(InvalidValueObjectException::class);

    PkceVerifier::fromString($value);
  }
}
