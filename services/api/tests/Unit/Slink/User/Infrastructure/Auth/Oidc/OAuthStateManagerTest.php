<?php

declare(strict_types=1);

namespace Unit\Slink\User\Infrastructure\Auth\Oidc;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\User\Domain\Exception\OAuthStateExpiredException;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationRequest;
use Slink\User\Domain\ValueObject\OAuth\OAuthContext;
use Slink\User\Domain\ValueObject\OAuth\OAuthState;
use Slink\User\Domain\ValueObject\OAuth\PkceChallenge;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;
use Slink\User\Domain\ValueObject\OAuth\RedirectUri;
use Slink\User\Infrastructure\Auth\Oidc\OAuthStateManager;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class OAuthStateManagerTest extends TestCase {
  private ArrayAdapter $cache;
  private OAuthStateManager $manager;

  protected function setUp(): void {
    $this->cache = new ArrayAdapter(maxItems: 10);
    $this->manager = new OAuthStateManager($this->cache, new LockFactory(new InMemoryStore()));
  }

  #[Test]
  public function itReturnsTheStoredContextForItsState(): void {
    $context = $this->context();
    $this->manager->store($context);

    $consumed = $this->manager->consume($context->getState());

    $this->assertSame($context->toPayload(), $consumed->toPayload());
  }

  #[Test]
  public function itConsumesAStateOnlyOnce(): void {
    $context = $this->context();
    $this->manager->store($context);
    $this->manager->consume($context->getState());

    $this->expectException(OAuthStateExpiredException::class);

    $this->manager->consume($context->getState());
  }

  #[Test]
  public function itWritesNothingForAnUnknownState(): void {
    try {
      $this->manager->consume(OAuthState::generate());
      $this->fail('Unknown state was accepted');
    } catch (OAuthStateExpiredException) {
      $this->assertSame([], $this->cache->getValues());
    }
  }

  #[Test]
  public function itTreatsANullEntryLeftByTheOldConsumeAsExpired(): void {
    $state = OAuthState::fromString('legacy-state');
    $this->cache->get('oauth_state_' . hash('sha256', $state->toString()), fn (): null => null);

    try {
      $this->manager->consume($state);
      $this->fail('Null entry was accepted');
    } catch (OAuthStateExpiredException) {
      $this->assertSame([], $this->cache->getValues());
    }
  }

  private function context(): OAuthContext {
    return OAuthContext::create(
      AuthorizationRequest::start(ProviderSlug::fromString('keycloak'), RedirectUri::fromString('https://app.test/profile/sso/callback')),
      PkceChallenge::fromString('E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM'),
    );
  }
}
