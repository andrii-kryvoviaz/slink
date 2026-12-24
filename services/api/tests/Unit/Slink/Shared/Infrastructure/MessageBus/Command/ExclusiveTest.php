<?php

declare(strict_types=1);

namespace Unit\Slink\Shared\Infrastructure\MessageBus\Command;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Slink\Shared\Infrastructure\MessageBus\Command\Exclusive;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Stamp\HandledStamp;

final class ExclusiveTest extends TestCase {
  private LockFactory $locks;
  private Exclusive $exclusive;
  private MessageBus $bus;

  protected function setUp(): void {
    $this->locks = new LockFactory(new InMemoryStore());
    $this->exclusive = new Exclusive($this->locks, new NullLogger());
    $this->bus = $this->createBus($this->exclusive);
  }

  #[Test]
  public function itHoldsTheLockUntilTheCommandEnds(): void {
    $this->bus->dispatch(function (): void {
      $this->exclusive->hold('user.1');
      $this->exclusive->hold('user.2');

      self::assertSame([false, false, true], [$this->isFree('user.1'), $this->isFree('user.2'), $this->isFree('user.3')]);
    });

    self::assertSame([true, true], [$this->isFree('user.1'), $this->isFree('user.2')]);
  }

  #[Test]
  public function itReleasesTheLockWhenTheCommandFails(): void {
    try {
      $this->bus->dispatch(function (): void {
        $this->exclusive->hold('user.1');

        throw new \DomainException('failed');
      });
      self::fail('The failure was swallowed');
    } catch (\Throwable $exception) {
      self::assertSame('failed', $exception->getPrevious()?->getMessage());
    }

    self::assertTrue($this->isFree('user.1'));
  }

  #[Test]
  public function itLeavesTheLocksOfTheOuterCommandToIt(): void {
    $this->bus->dispatch(function (): void {
      $this->exclusive->hold('user.1');

      $this->bus->dispatch(function (): void {
        $this->exclusive->hold('user.1');
        $this->exclusive->hold('user.2');
      });

      self::assertSame([false, true], [$this->isFree('user.1'), $this->isFree('user.2')]);
    });

    self::assertTrue($this->isFree('user.1'));
  }

  #[Test]
  public function itLocksNothingOutsideACommand(): void {
    $this->exclusive->hold('user.1');

    self::assertTrue($this->isFree('user.1'));

    $this->bus->dispatch(static function (): void {});
    $this->exclusive->hold('user.1');

    self::assertTrue($this->isFree('user.1'));
  }

  #[Test]
  public function itKeepsTheResultAndReleasesTheOtherLocksWhenOneCannotBeReleased(): void {
    $store = $this->createMock(PersistingStoreInterface::class);
    $store->method('exists')->willReturn(true);
    $store->expects($this->exactly(2))->method('delete')->willThrowException(new \RuntimeException('store is gone'));
    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->exactly(2))->method('error');
    $exclusive = new Exclusive(new LockFactory($store), $logger);

    $envelope = $this->createBus($exclusive)->dispatch(static function () use ($exclusive): string {
      $exclusive->hold('user.1');
      $exclusive->hold('user.2');

      return 'committed';
    });

    self::assertSame('committed', $envelope->last(HandledStamp::class)?->getResult());
  }

  private function createBus(Exclusive $exclusive): MessageBus {
    return new MessageBus([
      $exclusive,
      new HandleMessageMiddleware(new HandlersLocator([\Closure::class => [static fn (\Closure $command) => $command()]])),
    ]);
  }

  private function isFree(string $name): bool {
    $lock = $this->locks->createLock($name);
    $free = $lock->acquire();

    if ($free) {
      $lock->release();
    }

    return $free;
  }
}
