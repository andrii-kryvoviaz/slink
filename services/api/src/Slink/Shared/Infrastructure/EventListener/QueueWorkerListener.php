<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\EventListener;

use Doctrine\DBAL\Connection;
use Pdo\Sqlite;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\Event\WorkerStartedEvent;
use Symfony\Component\Messenger\Event\WorkerStoppedEvent;

#[AsEventListener(event: WorkerStartedEvent::class)]
#[AsEventListener(event: WorkerRunningEvent::class)]
#[AsEventListener(event: WorkerStoppedEvent::class)]
final readonly class QueueWorkerListener {
  /**
   * @param list<string> $queues
   */
  public function __construct(
    private Connection $connection,
    #[Autowire('%slink.message_queues%')]
    private array $queues,
  ) {
  }

  public function __invoke(WorkerStartedEvent|WorkerRunningEvent|WorkerStoppedEvent $event): void {
    if (array_intersect($this->queues, $event->getWorker()->getMetadata()->getTransportNames()) === []) {
      return;
    }

    $native = $this->connection->getNativeConnection();

    if (!$native instanceof Sqlite) {
      return;
    }

    $mode = Sqlite::TRANSACTION_MODE_IMMEDIATE;

    if ($event instanceof WorkerStoppedEvent) {
      $mode = Sqlite::TRANSACTION_MODE_DEFERRED;
    }

    $native->setAttribute(Sqlite::ATTR_TRANSACTION_MODE, $mode);
  }
}
