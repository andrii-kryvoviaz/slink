<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\MessageBus\Middleware;

use Slink\Shared\Application\Persistence\Transactional;
use Slink\Shared\Application\Persistence\TransactionInterface;
use Slink\Shared\Domain\Attribute\Marks;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Handler\HandlersLocatorInterface;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

final readonly class Transact implements MiddlewareInterface {
  public function __construct(
    #[Autowire(service: 'messenger.bus.command.messenger.handlers_locator')]
    private HandlersLocatorInterface $handlers,
    private TransactionInterface $transaction,
  ) {
  }

  public function handle(Envelope $envelope, StackInterface $stack): Envelope {
    if (!$this->isTransactional($envelope)) {
      return $stack->next()->handle($envelope, $stack);
    }

    return $this->transaction->run(static fn (): Envelope => $stack->next()->handle($envelope, $stack));
  }

  private function isTransactional(Envelope $envelope): bool {
    foreach ($this->handlers->getHandlers($envelope) as $handler) {
      /** @var class-string $class */
      $class = explode('::', $handler->getName())[0];

      if (Marks::on($class)->has(Transactional::class)) {
        return true;
      }
    }

    return false;
  }
}
