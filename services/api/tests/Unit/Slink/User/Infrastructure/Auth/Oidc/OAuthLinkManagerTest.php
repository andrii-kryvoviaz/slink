<?php

declare(strict_types=1);

namespace Unit\Slink\User\Infrastructure\Auth\Oidc;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Exception\OAuthLinkExpiredException;
use Slink\User\Domain\ValueObject\DisplayName;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\OAuth\LinkToken;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;
use Slink\User\Domain\ValueObject\OAuth\OAuthSubject;
use Slink\User\Domain\ValueObject\OAuth\PendingLink;
use Slink\User\Infrastructure\Auth\Oidc\OAuthLinkManager;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class OAuthLinkManagerTest extends TestCase {
  use ClockSensitiveTrait;

  private ArrayAdapter $cache;
  private OAuthLinkManager $manager;

  protected function setUp(): void {
    $this->cache = new ArrayAdapter(maxItems: 10, clock: new Clock());
    $this->manager = new OAuthLinkManager($this->cache, new LockFactory(new InMemoryStore()));
  }

  #[Test]
  public function itReturnsTheStoredLinkWithTheAttemptCounted(): void {
    $link = $this->link();

    $attempted = $this->manager->attempt($this->manager->store($link));

    $this->assertSame([...$link->toPayload(), 'attempts' => 1], $attempted->toPayload());
  }

  #[Test]
  public function itKeepsTheTokenOutOfTheCache(): void {
    $token = $this->manager->store($this->link());

    $values = $this->cache->getValues();
    $this->assertSame(['oauth_link_' . hash('sha256', $token->toString())], \array_keys($values));
    $this->assertStringNotContainsString($token->toString(), \serialize($values));
  }

  #[Test]
  public function itHandsTheLinkOutFiveTimesAtMost(): void {
    $token = $this->manager->store($this->link());

    $exhausted = [];
    for ($attempt = 1; $attempt <= 5; $attempt++) {
      $exhausted[] = $this->manager->attempt($token)->isExhausted();
    }

    $this->assertSame([false, false, false, false, true], $exhausted);
    $this->assertSame([], $this->cache->getValues());

    $this->expectException(OAuthLinkExpiredException::class);
    $this->manager->attempt($token);
  }

  #[Test]
  public function itDoesNotProlongTheLinkWithAnAttempt(): void {
    self::mockTime('2026-01-01 12:00:00');
    $token = $this->manager->store($this->link());

    self::mockTime('2026-01-01 12:04:59');
    $this->manager->attempt($token);

    self::mockTime('2026-01-01 12:05:00');
    $this->expectException(OAuthLinkExpiredException::class);
    $this->manager->attempt($token);
  }

  #[Test]
  public function itForgetsALink(): void {
    $token = $this->manager->store($this->link());

    $this->manager->forget($token);

    $this->expectException(OAuthLinkExpiredException::class);
    $this->manager->attempt($token);
  }

  #[Test]
  public function itWritesNothingForAnUnknownToken(): void {
    try {
      $this->manager->attempt(LinkToken::generate());
      $this->fail('Unknown token was accepted');
    } catch (OAuthLinkExpiredException) {
      $this->assertSame([], $this->cache->getValues());
    }
  }

  private function link(): PendingLink {
    return PendingLink::create(ID::generate(), new OAuthIdentity(
      OAuthSubject::fromPrimitives('acme', 'realm:subject-owner'),
      Email::fromString('owner@local.test'),
      DisplayName::fromString('Owner'),
      true,
      'owner',
    ));
  }
}
