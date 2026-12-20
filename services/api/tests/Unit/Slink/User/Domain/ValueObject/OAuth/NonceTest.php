<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain\ValueObject\OAuth;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\User\Domain\ValueObject\OAuth\Nonce;

final class NonceTest extends TestCase {

  #[Test]
  public function itGeneratesSixtyFourHexCharacters(): void {
    $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', Nonce::generate()->toString());
  }

  #[Test]
  public function itGeneratesADifferentValueEachTime(): void {
    $this->assertNotSame(Nonce::generate()->toString(), Nonce::generate()->toString());
  }

  #[Test]
  public function itMatchesOnlyItsOwnValue(): void {
    $nonce = Nonce::generate();

    $this->assertTrue($nonce->matches($nonce->toString()));
    $this->assertFalse($nonce->matches(Nonce::generate()->toString()));
    $this->assertFalse($nonce->matches(null));
  }
}
