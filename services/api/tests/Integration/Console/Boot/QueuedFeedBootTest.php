<?php

declare(strict_types=1);

namespace Tests\Integration\Console\Boot;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\StampInterface;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Migration\Baseline;
use Tests\Integration\Migration\MigratesFromBaseline;

#[Group('sc-2141')]
final class QueuedFeedBootTest extends HttpTestCase {
  use MigratesFromBaseline;
  use RunsBootCommand;

  private const string RETIRED = 'Slink\\Image\\Infrastructure\\Message\\ImageFeedChanged';
  private const string IMAGE = '22222222-2222-4222-8222-222222222222';
  private const string QUEUED_AT = '2025-01-01 00:00:00';

  private string $copies = '';

  protected function tearDown(): void {
    parent::tearDown();

    if ($this->copies !== '') {
      foreach (\glob($this->copies . '*') ?: [] as $file) {
        @\unlink($file);
      }
    }
  }

  #[Test]
  public function bootingAPreviousReleaseDropsItsQueuedFeedMessagesAndKeepsEveryOtherMessage(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $this->copies = \substr($this->path($legacy), 0, -\strlen('.db'));
    [$status, $output] = $this->consoleResult(['command' => 'messenger:setup-transports', 'transport' => 'feed']);
    self::assertSame(0, $status, $output);

    $failure = new SentToFailureTransportStamp('feed');
    $kept = self::encoded(new Envelope(new \DateTimeImmutable('2025-01-02T03:04:05Z')));
    $keptFailure = self::encoded(new Envelope(new \DateInterval('P3D'), [$failure]));
    $this->queue($legacy, 'feed', self::retired());
    $this->queue($legacy, 'feed', $kept);
    $this->queue($legacy, 'feed_failed', self::retired($failure));
    $this->queue($legacy, 'feed_failed', $keptFailure);

    [$status, $output] = $this->bootResult();

    self::assertSame(0, $status, $output);
    self::assertSame(
      [
        ['queue_name' => 'feed', 'body' => $kept],
        ['queue_name' => 'feed_failed', 'body' => $keptFailure],
      ],
      $this->connection()->fetchAllAssociative('SELECT queue_name, body FROM message_queue ORDER BY queue_name'),
    );
  }

  private function queue(Connection $connection, string $queue, string $body): void {
    $connection->insert('message_queue', [
      'body' => $body,
      'headers' => '[]',
      'queue_name' => $queue,
      'created_at' => self::QUEUED_AT,
      'available_at' => self::QUEUED_AT,
    ]);
  }

  private static function retired(StampInterface ...$stamps): string {
    $message = \sprintf('O:%d:"%s":1:{s:7:"imageId";s:36:"%s";}', \strlen(self::RETIRED), self::RETIRED, self::IMAGE);

    return \addslashes(\str_replace(
      \serialize(new \stdClass()),
      $message,
      \serialize(new Envelope(new \stdClass(), \array_values($stamps))),
    ));
  }

  private static function encoded(Envelope $envelope): string {
    return \addslashes(\serialize($envelope));
  }
}
