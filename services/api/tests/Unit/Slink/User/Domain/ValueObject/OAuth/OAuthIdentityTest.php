<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain\ValueObject\OAuth;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;
use Slink\User\Domain\ValueObject\OAuth\TokenClaims;

final class OAuthIdentityTest extends TestCase {

  #[Test]
  #[Group('sc-1129')]
  public function itCarriesPreferredUsernameFromTokenClaims(): void {
    $identity = $this->identityFromClaims(['name' => 'Andrii Kryvoviaz', 'preferred_username' => 'andy']);

    $this->assertSame('andy', $identity->getPreferredUsername());
  }

  /**
   * @param array<string, mixed> $claims
   */
  private function identityFromClaims(array $claims): OAuthIdentity {
    return OAuthIdentity::fromTokenClaims(
      TokenClaims::fromPayload([
        'iss' => 'https://id.example.com',
        'sub' => 'subject-1',
        'email' => 'andy@example.com',
        'email_verified' => true,
        ...$claims,
      ]),
      ProviderSlug::fromString('pocket-id'),
    );
  }
}
