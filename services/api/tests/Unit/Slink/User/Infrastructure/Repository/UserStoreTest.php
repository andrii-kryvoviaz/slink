<?php

declare(strict_types=1);

namespace Unit\Slink\User\Infrastructure\Repository;

use EventSauce\EventSourcing\MessageDispatcher;
use EventSauce\EventSourcing\MessageRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Slink\Shared\Application\Lock\LocksInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Repository\CheckUserByRefreshTokenInterface;
use Slink\User\Domain\ValueObject\Auth\HashedRefreshToken;
use Slink\User\Infrastructure\Repository\UserStore;

final class UserStoreTest extends TestCase {
  #[Test]
  public function itLocksTheUserBeforeLoadingIt(): void {
    $id = ID::generate();
    $calls = [];

    $locks = $this->createStub(LocksInterface::class);
    $locks->method('hold')->willReturnCallback(static function (string $name) use (&$calls): void {
      $calls[] = $name;
    });

    $this->createStore($locks, static function () use (&$calls): void {
      $calls[] = 'load';
    })->get($id);

    self::assertSame(['user.' . $id->toString(), 'load'], $calls);
  }

  #[Test]
  public function itFindsNobodyWhenTheRefreshTokenIsGoneOnceTheUserIsLocked(): void {
    $owner = Uuid::uuid4();
    $token = HashedRefreshToken::encode($owner->toString() . '.' . (\time() + 60));

    $check = $this->createStub(CheckUserByRefreshTokenInterface::class);
    $check->method('existsByRefreshToken')->willReturnCallback(static function () use (&$owner) {
      return $owner;
    });

    $kept = $this->createStore($this->createStub(LocksInterface::class));
    $kept->setGetUserByRefreshToken($check);
    self::assertNotNull($kept->getByRefreshToken($token));

    $locks = $this->createStub(LocksInterface::class);
    $locks->method('hold')->willReturnCallback(static function () use (&$owner): void {
      $owner = null;
    });

    $deleted = $this->createStore($locks);
    $deleted->setGetUserByRefreshToken($check);
    self::assertNull($deleted->getByRefreshToken($token));
  }

  private function createStore(LocksInterface $locks, ?\Closure $onLoad = null): UserStore {
    $messages = $this->createStub(MessageRepository::class);
    $messages->method('retrieveAll')->willReturnCallback(static function () use ($onLoad): \Generator {
      $onLoad?->__invoke();

      yield from [];

      return 0;
    });

    $store = new UserStore($messages, $this->createStub(MessageDispatcher::class));
    $store->setLocks($locks);

    return $store;
  }
}
