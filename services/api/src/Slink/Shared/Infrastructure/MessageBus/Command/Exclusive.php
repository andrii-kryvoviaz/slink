<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\MessageBus\Command;

use Psr\Log\LoggerInterface;
use Slink\Shared\Application\Lock\LocksInterface;
use Symfony\Component\Lock\Exception\LockReleasingException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageMiddleware;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

#[AsMessageMiddleware(bus: 'messenger.bus.command', before: 'handle_message')]
final class Exclusive implements LocksInterface, MiddlewareInterface {
  private const float TTL = 30.0;

  /**
   * @var list<array<string, LockInterface>>
   */
  private array $_commands = [];

  public function __construct(
    private readonly LockFactory $lockFactory,
    private readonly LoggerInterface $logger,
  ) {
  }

  #[\Override]
  public function hold(string $name): void {
    $current = \array_key_last($this->_commands);

    if ($current === null || \array_any($this->_commands, static fn (array $locks): bool => isset($locks[$name]))) {
      return;
    }

    $lock = $this->lockFactory->createLock($name, self::TTL, autoRelease: false);
    $lock->acquire(true);

    $this->_commands[$current][$name] = $lock;
  }

  #[\Override]
  public function handle(Envelope $envelope, StackInterface $stack): Envelope {
    $this->_commands[] = [];

    try {
      return $stack->next()->handle($envelope, $stack);
    } finally {
      foreach (\array_pop($this->_commands) as $lock) {
        $this->release($lock);
      }
    }
  }

  private function release(LockInterface $lock): void {
    try {
      $lock->release();
    } catch (LockReleasingException $exception) {
      $this->logger->error($exception->getMessage(), ['exception' => $exception]);
    }
  }
}
