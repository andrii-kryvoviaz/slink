<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Concurrency;

use Doctrine\ORM\Events;
use Slink\Shared\Infrastructure\MessageBus\Command\MessengerCommandBus;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Transaction;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\MessageBusInterface;
use Tests\Integration\Http\Double\FlushInterleaver;
use Tests\Integration\Http\Double\LoadInterleaver;
use Tests\Integration\Http\Double\TransactionInterleaver;
use Tests\Integration\Http\Double\ViewCountInterleavingCommandBus;
use Tests\Integration\Http\Double\WriteInterleaver;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Http\Image\DrivesFeedDelivery;
use Tests\Integration\Http\Store\BootsIndependentKernels;

abstract class ConcurrentRequestTestCase extends HttpTestCase {
  use BootsIndependentKernels;
  use DrivesFeedDelivery;

  private ViewCountInterleavingCommandBus $viewCountBus;
  private TransactionInterleaver $transaction;
  private ?FlushInterleaver $flushInterleaver = null;
  private ?LoadInterleaver $loadInterleaver = null;
  private ?\Throwable $interleavedFailure = null;

  protected function setUp(): void {
    parent::setUp();

    $this->recordFeedPublications();

    $container = static::getContainer();
    $this->transaction = new TransactionInterleaver(new Transaction($this->entityManager()));
    $container->set(Transaction::class, $this->transaction);
    /** @var MessageBusInterface $messageBus */
    $messageBus = $container->get('messenger.bus.command');
    $this->viewCountBus = new ViewCountInterleavingCommandBus(new MessengerCommandBus($messageBus));
    $container->set(MessengerCommandBus::class, $this->viewCountBus);
  }

  protected function tearDown(): void {
    WriteInterleaver::before(null);
    $this->shutDownIndependentKernels();

    parent::tearDown();
  }

  protected function assertPostConditions(): void {
    self::assertTrue($this->flushInterleaver?->hasRun() ?? true, 'The request never reached its flush.');
    self::assertTrue($this->loadInterleaver?->hasRun() ?? true, 'The request never loaded the awaited rows.');
    self::assertTrue($this->transaction->hasRun(), 'The request never started its transaction.');
    self::assertTrue(WriteInterleaver::hasRun(), 'The request never reached its direct write.');
    self::assertFalse($this->viewCountBus->hasPendingWrite(), 'The request never reached its view count.');
  }

  protected function onNotSuccessfulTest(\Throwable $failure): never {
    throw $this->interleavedFailure ?? $failure;
  }

  /**
   * @param array<string, string> $server
   */
  #[\Override]
  protected function apiRequest(
    string $method,
    string $path,
    ?string $token = null,
    array $server = [],
    ?string $body = null,
  ): int {
    $this->entityManager()->clear();

    return parent::apiRequest($method, $path, $token, $server, $body);
  }

  protected function beforeTheNextFlush(\Closure $write): void {
    $this->flushInterleaver = new FlushInterleaver($this->recordingFailure($write));
    $this->entityManager()->getEventManager()->addEventListener([Events::preFlush], $this->flushInterleaver);
  }

  protected function beforeTheNextTransaction(\Closure $write): void {
    $this->transaction->before($this->recordingFailure($write));
  }

  protected function beforeTheNextDirectWrite(\Closure $write): void {
    WriteInterleaver::before($this->recordingFailure($write));
  }

  /**
   * @param class-string $entityClass
   */
  protected function afterTheNextLoadOf(string $entityClass, \Closure $write): void {
    $this->loadInterleaver = new LoadInterleaver($entityClass, $this->recordingFailure($write));
    $this->entityManager()->getEventManager()->addEventListener([Events::postLoad], $this->loadInterleaver);
  }

  protected function beforeTheNextViewCount(\Closure $write): void {
    $this->viewCountBus->beforeNextViewCount($this->recordingFailure($write));
  }

  private function recordingFailure(\Closure $write): \Closure {
    return function () use ($write): void {
      try {
        $write();
      } catch (\Throwable $failure) {
        $this->interleavedFailure = $failure;

        throw $failure;
      }
    };
  }

  /**
   * @param array<mixed>|null $body
   * @return array{status: int, body: string}
   */
  protected function requestFromAnotherKernel(string $method, string $path, ?string $token = null, ?array $body = null): array {
    $server = ['CONTENT_TYPE' => 'application/json'];

    if ($token !== null) {
      $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
    }

    $content = null;

    if ($body !== null) {
      $content = \json_encode($body, JSON_THROW_ON_ERROR);
    }

    $response = $this->independentKernel()->handle(Request::create($path, $method, [], [], [], $server, $content));

    \ob_start();
    $response->sendContent();
    $responseBody = (string) \ob_get_clean();

    return ['status' => $response->getStatusCode(), 'body' => $responseBody];
  }

  protected function imageColumn(string $imageId, string $column): mixed {
    return $this->connection()->fetchOne(
      \sprintf('SELECT %s FROM media WHERE uuid = ?', $column),
      [$imageId],
    );
  }

  protected function responseBytes(): string {
    return (string) $this->client->getInternalResponse()->getContent();
  }
}
