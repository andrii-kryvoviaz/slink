<?php

declare(strict_types=1);

namespace Unit\Slink\User\Application\Command\MoveOAuthProvider;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Command\MoveOAuthProvider\MoveOAuthProviderCommand;
use Slink\User\Application\Command\MoveOAuthProvider\MoveOAuthProviderHandler;
use Slink\User\Domain\Enum\ApprovalPolicy;
use Slink\User\Domain\Enum\RegistrationPolicy;
use Slink\User\Domain\Exception\OAuthProviderNotFoundException;
use Slink\User\Domain\OAuthProvider;
use Slink\User\Domain\Repository\OAuthProviderRepositoryInterface;
use Slink\User\Domain\Repository\OAuthProviderStoreRepositoryInterface;
use Slink\User\Domain\ValueObject\OAuth\ClientId;
use Slink\User\Domain\ValueObject\OAuth\ClientSecret;
use Slink\User\Domain\ValueObject\OAuth\DiscoveryUrl;
use Slink\User\Domain\ValueObject\OAuth\OAuthScopes;
use Slink\User\Domain\ValueObject\OAuth\OAuthType;
use Slink\User\Domain\ValueObject\OAuth\ProviderName;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;
use Slink\User\Infrastructure\ReadModel\View\OAuthProviderView;

final class MoveOAuthProviderHandlerTest extends TestCase {

  /**
   * @param array<int, float> $expected
   */
  #[Test]
  #[TestWith([4, 2, 0, [2 => 0.0, 0 => 1.0, 1 => 2.0]], 'earlier')]
  #[TestWith([4, 0, 2, [1 => 0.0, 2 => 1.0, 0 => 2.0]], 'later')]
  #[TestWith([3, 0, 99, [1 => 0.0, 2 => 1.0, 0 => 2.0]], 'beyond the end')]
  public function itReordersProvidersWithoutTouchingOtherFields(int $count, int $moved, int $position, array $expected): void {
    $ids = $this->generateIds($count);
    $stored = [];

    $providerStore = $this->createStub(OAuthProviderStoreRepositoryInterface::class);
    $providerStore->method('get')->willReturnCallback($this->createProvider(...));
    $providerStore->method('store')->willReturnCallback(function (OAuthProvider $provider) use (&$stored, $ids): void {
      foreach ($provider->releaseEvents() as $event) {
        $index = \array_search($provider->aggregateRootId()->toString(), $ids, true);
        $changes = \array_filter(\get_object_vars($event), static fn (mixed $value): bool => $value !== null);
        $stored[$index] = \array_diff_key($changes, ['id' => true]);
      }
    });

    $handler = new MoveOAuthProviderHandler($providerStore, $this->createRepository($this->createOrderedProviders($ids)));

    $handler(new MoveOAuthProviderCommand($ids[$moved], $position));

    $this->assertSame(\array_map(static fn (float $sortOrder): array => ['sortOrder' => $sortOrder], $expected), $stored);
  }

  #[Test]
  public function itDoesNothingWhenPositionIsUnchanged(): void {
    $ids = $this->generateIds(3);
    $providers = $this->createOrderedProviders($ids);

    $repository = $this->createRepository($providers);

    $providerStore = $this->createMock(OAuthProviderStoreRepositoryInterface::class);
    $providerStore->expects($this->never())->method('get');
    $providerStore->expects($this->never())->method('store');

    $handler = new MoveOAuthProviderHandler($providerStore, $repository);

    $handler(new MoveOAuthProviderCommand($ids[1], 1));
  }

  #[Test]
  public function itThrowsWhenProviderIsNotFound(): void {
    $ids = $this->generateIds(2);
    $providers = $this->createOrderedProviders($ids);

    $repository = $this->createRepository($providers);

    $providerStore = $this->createMock(OAuthProviderStoreRepositoryInterface::class);
    $providerStore->expects($this->never())->method('get');
    $providerStore->expects($this->never())->method('store');

    $handler = new MoveOAuthProviderHandler($providerStore, $repository);

    $this->expectException(OAuthProviderNotFoundException::class);

    $handler(new MoveOAuthProviderCommand(ID::generate()->toString(), 0));
  }

  /**
   * @return array<int, string>
   */
  private function generateIds(int $count): array {
    return array_map(static fn(): string => ID::generate()->toString(), range(1, $count));
  }

  /**
   * @param array<int, string> $ids
   * @return array<int, OAuthProviderView>
   */
  private function createOrderedProviders(array $ids): array {
    return array_map(function (int $index) use ($ids): OAuthProviderView {
      $view = $this->createStub(OAuthProviderView::class);
      $view->method('getId')->willReturn($ids[$index]);
      $view->method('getSortOrder')->willReturn((float) $index);

      return $view;
    }, array_keys($ids));
  }

  /**
   * @param array<int, OAuthProviderView> $providers
   */
  private function createRepository(array $providers): OAuthProviderRepositoryInterface {
    $repository = $this->createMock(OAuthProviderRepositoryInterface::class);
    $repository->expects($this->once())
      ->method('getProviders')
      ->willReturn($providers);

    return $repository;
  }

  private function createProvider(ID $id): OAuthProvider {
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

    return $provider;
  }
}
