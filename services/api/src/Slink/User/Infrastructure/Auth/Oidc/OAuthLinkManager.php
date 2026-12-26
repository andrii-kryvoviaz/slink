<?php

declare(strict_types=1);

namespace Slink\User\Infrastructure\Auth\Oidc;

use Psr\Cache\CacheItemPoolInterface;
use Slink\User\Domain\Contracts\OAuthLinkManagerInterface;
use Slink\User\Domain\Exception\OAuthLinkExpiredException;
use Slink\User\Domain\ValueObject\OAuth\LinkToken;
use Slink\User\Domain\ValueObject\OAuth\PendingLink;
use Symfony\Component\Lock\LockFactory;

final readonly class OAuthLinkManager implements OAuthLinkManagerInterface {
  public function __construct(
    private CacheItemPoolInterface $cache,
    private LockFactory $lockFactory,
  ) {}

  #[\Override]
  public function store(PendingLink $link): LinkToken {
    $token = LinkToken::generate();
    $this->save(self::key($token), $link);

    return $token;
  }

  #[\Override]
  public function attempt(#[\SensitiveParameter] LinkToken $token): PendingLink {
    $key = self::key($token);

    return $this->locked($key, function () use ($key): PendingLink {
      $link = $this->find($key)->attempt();

      if ($link->isExhausted()) {
        $this->cache->deleteItem($key);
      } else {
        $this->save($key, $link);
      }

      return $link;
    });
  }

  #[\Override]
  public function forget(#[\SensitiveParameter] LinkToken $token): void {
    $key = self::key($token);

    $this->locked($key, fn (): bool => $this->cache->deleteItem($key));
  }

  private function find(string $key): PendingLink {
    /** @var array{userId: string, identity: array{subject: string, email: ?string, displayName: string, emailVerified: bool, preferredUsername: ?string}, expiresAt: int, attempts: int}|null $payload */
    $payload = $this->cache->getItem($key)->get();

    if (!is_array($payload)) {
      throw new OAuthLinkExpiredException();
    }

    $link = PendingLink::fromPayload($payload);

    if ($link->isExpired()) {
      throw new OAuthLinkExpiredException();
    }

    return $link;
  }

  private function save(string $key, PendingLink $link): void {
    $item = $this->cache->getItem($key);
    $item->set($link->toPayload());
    $item->expiresAt($link->getExpiresAt());

    $this->cache->save($item);
  }

  /**
   * @template T
   * @param callable(): T $operation
   * @return T
   */
  private function locked(string $key, callable $operation): mixed {
    $lock = $this->lockFactory->createLock('lock_' . $key, ttl: 10);
    $lock->acquire(true);

    try {
      return $operation();
    } finally {
      $lock->release();
    }
  }

  private static function key(#[\SensitiveParameter] LinkToken $token): string {
    return 'oauth_link_' . hash('sha256', $token->toString());
  }
}
