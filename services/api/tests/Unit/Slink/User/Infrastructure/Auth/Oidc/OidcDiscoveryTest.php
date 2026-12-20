<?php

declare(strict_types=1);

namespace Unit\Slink\User\Infrastructure\Auth\Oidc;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\User\Domain\ValueObject\OAuth\DiscoveryUrl;
use Slink\User\Infrastructure\Auth\Oidc\OidcDiscovery;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class OidcDiscoveryTest extends TestCase {

  /**
   * @return iterable<string, array{array<string, mixed>, bool}>
   */
  public static function advertisements(): iterable {
    yield 'advertised' => [['authorization_response_iss_parameter_supported' => true], true];
    yield 'not advertised' => [['authorization_response_iss_parameter_supported' => false], false];
    yield 'absent' => [[], false];
    yield 'non-boolean' => [['authorization_response_iss_parameter_supported' => 'true'], false];
  }

  /**
   * @param array<string, mixed> $advertisement
   */
  #[Test]
  #[DataProvider('advertisements')]
  public function itRequiresTheIssuerParameterOnlyWhenAdvertisedAsTrue(array $advertisement, bool $required): void {
    $discovery = new OidcDiscovery(
      new MockHttpClient(new JsonMockResponse([
        'authorization_endpoint' => 'https://sso.test/auth',
        'token_endpoint' => 'https://sso.test/token',
        'userinfo_endpoint' => 'https://sso.test/userinfo',
        'jwks_uri' => 'https://sso.test/jwks',
        'issuer' => 'https://sso.test',
        ...$advertisement,
      ])),
      new ArrayAdapter(),
    );

    $document = $discovery->discover(DiscoveryUrl::fromString('https://sso.test'));

    $this->assertSame($required, !$document->accepts(null));
  }
}
