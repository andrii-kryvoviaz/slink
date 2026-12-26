<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1220')]
final class BatchReassignFlushFailureTest extends HttpTestCase {
  private function connection(): Connection {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager->getConnection();
  }

  /**
   * @return list<string>
   */
  private function itemIdsOf(string $collectionId): array {
    /** @var list<string> $itemIds */
    $itemIds = $this->connection()->fetchFirstColumn(
      'SELECT resource_id FROM item WHERE root_id = ? ORDER BY position',
      [$collectionId],
    );

    return $itemIds;
  }

  /**
   * @return list<string>
   */
  private function tagIdsOf(string $imageId): array {
    /** @var list<string> $tagIds */
    $tagIds = $this->connection()->fetchFirstColumn('SELECT tag_id FROM resource_tag WHERE resource_id = ?', [$imageId]);

    return $tagIds;
  }

  #[Test]
  public function aFailedFlushOnOneImageFailsOnlyThatImageAndTheRestOfTheBatchStillCommits(): void {
    $this->createUser('batch-flush-owner@local.test', 'batchflushowner', self::PASSWORD);
    $token = $this->login('batchflushowner', self::PASSWORD);
    $collectionId = $this->createCollection($token);
    $tagId = $this->createTag($token, 'after-failure');
    $firstId = $this->uploadImage($token, false);
    $brokenId = $this->uploadImage($token, false);
    $lastId = $this->uploadImage($token, false);
    $logger = static::getContainer()->get('logger');
    self::assertInstanceOf(Logger::class, $logger);
    $logs = new TestHandler();
    $logger->pushHandler($logs);
    $connection = $this->connection();
    $connection->executeStatement(
      'CREATE TRIGGER fail_broken_item_insert BEFORE INSERT ON item WHEN NEW.resource_id = '
      . $connection->quote($brokenId)
      . " BEGIN SELECT RAISE(ABORT, 'injected item insert failure'); END",
    );

    try {
      $status = $this->apiRequest('PUT', '/api/media/batch', $token, ['CONTENT_TYPE' => 'application/json'], \json_encode([
        'assignments' => [
          $firstId => ['collectionIds' => [$collectionId]],
          $brokenId => ['collectionIds' => [$collectionId]],
          $lastId => ['collectionIds' => [$collectionId], 'tagIds' => [$tagId]],
        ],
      ], JSON_THROW_ON_ERROR));
    } finally {
      $connection->executeStatement('DROP TRIGGER fail_broken_item_insert');
    }

    self::assertSame(200, $status, (string) $this->client->getResponse()->getContent());

    /** @var array{processed: list<string>, failed: list<array{id: string, reason: string}>} $result */
    $result = $this->responsePayload()['data'] ?? $this->responsePayload();
    self::assertSame([$firstId, $lastId], $result['processed']);
    self::assertSame([$brokenId], \array_column($result['failed'], 'id'));
    self::assertSame('failed', $result['failed'][0]['reason']);

    $causes = [];

    foreach ($logs->getRecords() as $record) {
      if (($record->context['id'] ?? null) === $brokenId && ($record->context['exception'] ?? null) instanceof \Throwable) {
        $causes[] = $record->context['exception']->getMessage();
      }
    }

    self::assertCount(1, $causes);
    self::assertStringContainsString('injected item insert failure', $causes[0]);
    self::assertStringNotContainsString('closed', $causes[0]);
    self::assertSame([$firstId, $lastId], $this->itemIdsOf($collectionId));
    self::assertSame([$tagId], $this->tagIdsOf($lastId));
  }

  /**
   * @param array<string, array{collectionIds: list<mixed>}> $assignments
   * @return array{processed: list<string>, failed: list<string>}
   */
  private function reassign(string $token, array $assignments): array {
    self::assertSame(200, $this->sendJson('PUT', '/api/media/batch', $token, ['assignments' => $assignments]));

    /** @var array{processed: list<string>, failed: list<array{id: string, reason: string}>} $result */
    $result = $this->responsePayload();

    return ['processed' => $result['processed'], 'failed' => \array_column($result['failed'], 'id')];
  }

  #[Test]
  #[Group('sc-1221')]
  public function anImageWhoseSecondCollectionFailsToSaveKeepsNoEarlierCollectionChange(): void {
    $this->createUser('batch-flush-owner@local.test', 'batchflushowner', self::PASSWORD);
    $token = $this->login('batchflushowner', self::PASSWORD);
    $held = $this->createCollection($token);
    $first = $this->createCollection($token);
    $broken = $this->createCollection($token);
    $imageId = $this->uploadImage($token, false);
    $this->addImageToCollection($token, $held, $imageId);
    $connection = $this->connection();
    $connection->executeStatement(
      'CREATE TRIGGER fail_broken_item_insert BEFORE INSERT ON item WHEN NEW.root_id = '
      . $connection->quote($broken)
      . " BEGIN SELECT RAISE(ABORT, 'injected item insert failure'); END",
    );

    try {
      $result = $this->reassign($token, [$imageId => ['collectionIds' => [$first, $broken]]]);
    } finally {
      $connection->executeStatement('DROP TRIGGER fail_broken_item_insert');
    }

    self::assertSame(['processed' => [], 'failed' => [$imageId]], $result);
    self::assertSame([$imageId], $this->itemIdsOf($held));
    self::assertSame([], $this->itemIdsOf($first));
    self::assertSame([], $this->itemIdsOf($broken));
  }

  #[Test]
  #[Group('sc-1221')]
  public function anImageRefusedHalfwayLeavesNothingForTheNextImageToSave(): void {
    $this->createUser('batch-flush-owner@local.test', 'batchflushowner', self::PASSWORD);
    $token = $this->login('batchflushowner', self::PASSWORD);
    $collectionId = $this->createCollection($token);
    $refused = $this->uploadImage($token, false);
    $next = $this->uploadImage($token, false);

    $result = $this->reassign($token, [
      $refused => ['collectionIds' => [$collectionId, 1]],
      $next => ['collectionIds' => [$collectionId]],
    ]);

    self::assertSame(['processed' => [$next], 'failed' => [$refused]], $result);
    self::assertSame([$next], $this->itemIdsOf($collectionId));
  }
}
