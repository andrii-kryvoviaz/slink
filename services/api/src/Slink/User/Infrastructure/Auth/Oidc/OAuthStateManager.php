<?php

declare(strict_types=1);

namespace Slink\User\Infrastructure\Auth\Oidc;

use Psr\Cache\CacheItemPoolInterface;
use Slink\User\Domain\Contracts\OAuthStateManagerInterface;
use Slink\User\Domain\Exception\OAuthStateExpiredException;
use Slink\User\Domain\ValueObject\OAuth\OAuthContext;
use Slink\User\Domain\ValueObject\OAuth\OAuthState;
use Symfony\Component\Lock\LockFactory;

final readonly class OAuthStateManager implements OAuthStateManagerInterface {
  private const int TTL = 300;

  public function __construct(
    private CacheItemPoolInterface $cache,
    private LockFactory $lockFactory,
  ) {}

  #[\Override]
  public function store(OAuthContext $context): void {
    $item = $this->cache->getItem(self::key($context->getState()));
    $item->set($context->toPayload());
    $item->expiresAfter(self::TTL);

    $this->cache->save($item);
  }

  #[\Override]
  public function consume(OAuthState $state): OAuthContext {
    $key = self::key($state);
    $lock = $this->lockFactory->createLock('lock_' . $key, ttl: 10);

    if (!$lock->acquire()) {
      throw new OAuthStateExpiredException();
    }

    try {
      $item = $this->cache->getItem($key);

      if (!$item->isHit()) {
        throw new OAuthStateExpiredException();
      }

      $this->cache->deleteItem($key);

      /** @var array{request?: array{state: string, provider: string, redirectUri: string, verifier: string, nonce: string}, challenge?: string}|null $payload */
      $payload = $item->get();

      if (!is_array($payload)) {
        throw new OAuthStateExpiredException();
      }

      return OAuthContext::fromPayload($payload);
    } finally {
      $lock->release();
    }
  }

  private static function key(OAuthState $state): string {
    return 'oauth_state_' . hash('sha256', $state->toString());
  }
}
