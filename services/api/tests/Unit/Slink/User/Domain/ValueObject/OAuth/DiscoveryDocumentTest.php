<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain\ValueObject\OAuth;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\User\Domain\ValueObject\OAuth\DiscoveryDocument;
use Slink\User\Domain\ValueObject\OAuth\Issuer;

final class DiscoveryDocumentTest extends TestCase {
  private const string ISSUER = 'https://sso.test/realms/main';

  #[Test]
  public function itAcceptsTheDiscoveredIssuer(): void {
    $this->assertTrue($this->document(true)->accepts(Issuer::fromString(self::ISSUER)));
    $this->assertTrue($this->document(false)->accepts(Issuer::fromString(self::ISSUER)));
  }

  #[Test]
  public function itRejectsAnotherIssuer(): void {
    $this->assertFalse($this->document(true)->accepts(Issuer::fromString('https://sso.test/realms/other')));
    $this->assertFalse($this->document(false)->accepts(Issuer::fromString(self::ISSUER . '/')));
  }

  #[Test]
  public function itRequiresTheIssuerOnlyWhenTheProviderAdvertisesIt(): void {
    $this->assertFalse($this->document(true)->accepts(null));
    $this->assertTrue($this->document(false)->accepts(null));
  }

  #[Test]
  public function itDoesNotRequireTheIssuerForPayloadCachedBeforeTheFlagExisted(): void {
    $document = DiscoveryDocument::fromPayload([
      'authorizationEndpoint' => 'https://sso.test/auth',
      'tokenEndpoint' => 'https://sso.test/token',
      'userinfoEndpoint' => 'https://sso.test/userinfo',
      'jwksUri' => 'https://sso.test/jwks',
      'issuer' => self::ISSUER,
    ]);

    $this->assertTrue($document->accepts(null));
  }

  private function document(bool $issuerParameter): DiscoveryDocument {
    return DiscoveryDocument::fromPayload([
      'authorizationEndpoint' => 'https://sso.test/auth',
      'tokenEndpoint' => 'https://sso.test/token',
      'userinfoEndpoint' => 'https://sso.test/userinfo',
      'jwksUri' => 'https://sso.test/jwks',
      'issuer' => self::ISSUER,
      'issuerParameter' => $issuerParameter,
    ]);
  }
}
