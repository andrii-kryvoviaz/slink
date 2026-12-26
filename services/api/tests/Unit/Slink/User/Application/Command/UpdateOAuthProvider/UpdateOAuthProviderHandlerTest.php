<?php

declare(strict_types=1);

namespace Unit\Slink\User\Application\Command\UpdateOAuthProvider;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Command\UpdateOAuthProvider\UpdateOAuthProviderCommand;
use Slink\User\Application\Command\UpdateOAuthProvider\UpdateOAuthProviderHandler;
use Slink\User\Domain\Enum\ApprovalPolicy;
use Slink\User\Domain\Enum\RegistrationPolicy;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;
use Slink\User\Domain\OAuthProvider;
use Slink\User\Domain\Repository\OAuthProviderStoreRepositoryInterface;
use Slink\User\Domain\ValueObject\OAuth\ClientId;
use Slink\User\Domain\ValueObject\OAuth\ClientSecret;
use Slink\User\Domain\ValueObject\OAuth\DiscoveryUrl;
use Slink\User\Domain\ValueObject\OAuth\OAuthScopes;
use Slink\User\Domain\ValueObject\OAuth\OAuthType;
use Slink\User\Domain\ValueObject\OAuth\ProviderName;

final class UpdateOAuthProviderHandlerTest extends TestCase {

  #[Test]
  public function itUpdatesProvider(): void {
    $changes = $this->update(new UpdateOAuthProviderCommand(
      name: 'Updated Google',
      slug: 'google',
      type: 'oidc',
      clientId: 'new-client-id',
      clientSecret: 'new-client-secret',
      discoveryUrl: 'https://accounts.google.com/.well-known/openid-configuration',
      scopes: 'openid email',
      enabled: true,
      sortOrder: 2.0,
      registrationPolicy: 'allowed',
      approvalPolicy: 'none',
    ));

    $this->assertEquals([
      'name' => ProviderName::fromString('Updated Google'),
      'slug' => ProviderSlug::fromString('google'),
      'type' => OAuthType::fromString('oidc'),
      'clientId' => ClientId::fromString('new-client-id'),
      'clientSecret' => ClientSecret::fromString('new-client-secret'),
      'discoveryUrl' => DiscoveryUrl::fromString('https://accounts.google.com/.well-known/openid-configuration'),
      'scopes' => OAuthScopes::fromString('openid email'),
      'registrationPolicy' => RegistrationPolicy::Allowed,
      'approvalPolicy' => ApprovalPolicy::None,
      'enabled' => true,
      'sortOrder' => 2.0,
    ], $changes);
  }

  #[Test]
  public function itLeavesOmittedFieldsUnchanged(): void {
    $changes = $this->update(new UpdateOAuthProviderCommand(name: 'Updated Google'));

    $this->assertEquals(['name' => ProviderName::fromString('Updated Google')], $changes);
  }

  /**
   * @return array<string, mixed>
   */
  private function update(UpdateOAuthProviderCommand $command): array {
    $id = ID::generate();
    $provider = OAuthProvider::create(
      id: $id,
      name: ProviderName::fromString('Google'),
      slug: ProviderSlug::fromString('google'),
      type: OAuthType::fromString('oidc'),
      clientId: ClientId::fromString('client-id'),
      clientSecret: ClientSecret::fromString('client-secret'),
      discoveryUrl: DiscoveryUrl::fromString('https://accounts.google.com/.well-known/openid-configuration'),
      scopes: OAuthScopes::fromString('openid'),
      registrationPolicy: RegistrationPolicy::Inherit,
      approvalPolicy: ApprovalPolicy::Inherit,
      enabled: true,
    );
    $provider->releaseEvents();

    $providerStore = $this->createMock(OAuthProviderStoreRepositoryInterface::class);
    $providerStore->expects($this->once())
      ->method('get')
      ->with($this->callback(fn (ID $argId): bool => $argId->equals($id)))
      ->willReturn($provider);
    $providerStore->expects($this->once())->method('store')->with($provider);

    (new UpdateOAuthProviderHandler($providerStore))($command, $id->toString());

    $changes = \array_filter(\get_object_vars($provider->releaseEvents()[0]), static fn (mixed $value): bool => $value !== null);

    return \array_diff_key($changes, ['id' => true]);
  }
}
