<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\MessageBus\Middleware;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Persistence\Transactional;
use Slink\Shared\Application\Persistence\TransactionInterface;
use Slink\Shared\Infrastructure\MessageBus\Middleware\Transact;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

final class TransactTest extends TestCase {
  /** @var \ArrayObject<int, string> */
  private \ArrayObject $steps;

  protected function setUp(): void {
    $this->steps = new \ArrayObject();
  }

  private function dispatch(callable $handler): void {
    $steps = $this->steps;

    $transaction = new readonly class($steps) implements TransactionInterface {
      /**
       * @param \ArrayObject<int, string> $steps
       */
      public function __construct(private \ArrayObject $steps) {
      }

      public function run(callable $work): mixed {
        $this->steps[] = 'begin';
        $result = $work();
        $this->steps[] = 'commit';

        return $result;
      }
    };

    $rest = new readonly class($steps) implements MiddlewareInterface {
      /**
       * @param \ArrayObject<int, string> $steps
       */
      public function __construct(private \ArrayObject $steps) {
      }

      public function handle(Envelope $envelope, StackInterface $stack): Envelope {
        $this->steps[] = 'flush';

        return $stack->next()->handle($envelope, $stack);
      }
    };

    $handlers = new HandlersLocator([\stdClass::class => [$handler]]);

    new MessageBus([new Transact($handlers, $transaction), new HandleMessageMiddleware($handlers), $rest])->dispatch(new \stdClass());
  }

  #[Test]
  public function aMarkedHandlerAndTheRestOfTheBusRunInOneTransaction(): void {
    $this->dispatch(new #[Transactional] readonly class($this->steps) {
      /**
       * @param \ArrayObject<int, string> $steps
       */
      public function __construct(private \ArrayObject $steps) {
      }

      public function __invoke(\stdClass $message): void {
        $this->steps[] = 'handle';
      }
    });

    self::assertSame(['begin', 'handle', 'flush', 'commit'], $this->steps->getArrayCopy());
  }

  #[Test]
  public function aMarkedHandlerThatFailsReachesNoCommit(): void {
    try {
      $this->dispatch(new #[Transactional] class {
        public function __invoke(\stdClass $message): void {
          throw new \DomainException('refused');
        }
      });
      self::fail('The failure was swallowed.');
    } catch (HandlerFailedException $failure) {
      self::assertCount(1, $failure->getWrappedExceptions(\DomainException::class));
    }

    self::assertSame(['begin'], $this->steps->getArrayCopy());
  }

  #[Test]
  public function anUnmarkedHandlerRunsWithoutATransaction(): void {
    $this->dispatch(new readonly class($this->steps) {
      /**
       * @param \ArrayObject<int, string> $steps
       */
      public function __construct(private \ArrayObject $steps) {
      }

      public function __invoke(\stdClass $message): void {
        $this->steps[] = 'handle';
      }
    });

    self::assertSame(['handle', 'flush'], $this->steps->getArrayCopy());
  }

  #[Test]
  public function aClosureRunsWithoutATransaction(): void {
    $steps = $this->steps;

    $this->dispatch(static function (\stdClass $message) use ($steps): void {
      $steps[] = 'handle';
    });

    self::assertSame(['handle', 'flush'], $this->steps->getArrayCopy());
  }
}
