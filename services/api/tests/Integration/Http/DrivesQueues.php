<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

trait DrivesQueues {
  protected function queued(string $queue): int {
    return (int) $this->queues()->fetchOne('SELECT COUNT(*) FROM message_queue WHERE queue_name = ?', [$queue]);
  }

  protected function consume(string $queue): void {
    $count = $this->queued($queue);
    self::assertGreaterThan(0, $count, \sprintf('Nothing waits in the queue "%s".', $queue));
    $this->work($queue, $count);
  }

  protected function makePosters(): void {
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
    $entityManager->clear();
    $count = $this->queued('posters');

    if ($count > 0) {
      $this->work('posters', $count);
      $entityManager->clear();
    }
  }

  protected function work(string $queue, int $limit): void {
    $this->console([
      'command' => 'messenger:consume',
      'receivers' => [$queue],
      '--limit' => $limit,
      '--no-interaction' => true,
    ]);
  }

  protected function hasten(string $queue): void {
    $this->queues()->executeStatement(
      "UPDATE message_queue SET available_at = '2000-01-01 00:00:00', delivered_at = NULL WHERE queue_name = ?",
      [$queue],
    );
  }

  /** @param array<string, bool|int|string|list<string>> $arguments */
  protected function console(array $arguments): void {
    self::assertNotNull(self::$kernel);
    $application = new Application(self::$kernel);
    $application->setAutoExit(false);
    $output = new BufferedOutput();
    $status = $application->run(new ArrayInput($arguments), $output);
    self::assertSame(0, $status, $output->fetch());
  }

  private function queues(): Connection {
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

    return $entityManager->getConnection();
  }
}
