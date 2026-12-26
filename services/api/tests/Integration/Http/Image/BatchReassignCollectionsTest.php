<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\HttpTestCase;

final class BatchReassignCollectionsTest extends HttpTestCase {
  private function itemCount(string $collectionId, string $imageId): int {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return (int) $entityManager->getConnection()->fetchOne(
      'SELECT COUNT(*) FROM item WHERE root_id = ? AND resource_id = ?',
      [$collectionId, $imageId],
    );
  }

  #[Test]
  public function aRepeatedCollectionIdAddsTheImageOnce(): void {
    $this->createUser('batch-collections-owner@local.test', 'batchcollectionsowner', self::PASSWORD);
    $token = $this->login('batchcollectionsowner', self::PASSWORD);
    $imageId = $this->uploadImage($token, false);
    $collectionId = $this->createCollection($token);

    $status = $this->apiRequest('PUT', '/api/media/batch', $token, ['CONTENT_TYPE' => 'application/json'], \json_encode([
      'assignments' => [
        $imageId => ['collectionIds' => [$collectionId, $collectionId]],
      ],
    ], JSON_THROW_ON_ERROR));

    self::assertSame(200, $status, (string) $this->client->getResponse()->getContent());

    /** @var array{processed: list<string>, failed: list<array{id: string, reason: string}>} $result */
    $result = $this->responsePayload()['data'] ?? $this->responsePayload();
    self::assertSame([], $result['failed']);
    self::assertSame([$imageId], $result['processed']);
    self::assertSame(1, $this->itemCount($collectionId, $imageId));
  }

  #[Test]
  public function exploreIsNoCollectionToAssignAnImageTo(): void {
    $this->createUser('batch-collections-owner@local.test', 'batchcollectionsowner', self::PASSWORD);
    $token = $this->login('batchcollectionsowner', self::PASSWORD);
    $imageId = $this->uploadImage($token, false);

    self::assertSame(200, $this->sendJson('PUT', '/api/media/batch', $token, [
      'assignments' => [$imageId => ['collectionIds' => ['explore']]],
    ]));

    self::assertFalse($this->isListed($imageId));
  }

  #[Test]
  public function aBatchLoadsItsImagesAndCollectionsOnce(): void {
    $this->createUser('batch-collections-owner@local.test', 'batchcollectionsowner', self::PASSWORD);
    $token = $this->login('batchcollectionsowner', self::PASSWORD);
    $collectionIds = [$this->createCollection($token), $this->createCollection($token)];
    $tagId = $this->createTag($token, 'batch');
    $imageIds = \array_map(fn (): string => $this->uploadImage($token, false), \range(1, 10));

    $queries = $this->queriesOf(function () use ($token, $imageIds, $collectionIds, $tagId): void {
      self::assertSame(200, $this->sendJson('PUT', '/api/media/batch', $token, [
        'assignments' => \array_fill_keys($imageIds, ['collectionIds' => $collectionIds, 'tagIds' => [$tagId]]),
      ]));
    });

    self::assertCount(1, self::loading('media', $queries));
    self::assertCount(1, self::loading('feed', $queries));
    self::assertCount(1, self::loading('tag', $queries));

    foreach ($imageIds as $imageId) {
      self::assertSame(1, $this->countRowsByColumn('resource_tag', 'resource_id', $imageId));

      foreach ($collectionIds as $collectionId) {
        self::assertSame(1, $this->itemCount($collectionId, $imageId));
      }
    }
  }

  /**
   * @return list<string>
   */
  private function queriesOf(\Closure $change): array {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $entityManager->clear();
    $holder->reset();

    $change();

    /** @var list<array{sql: string}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];

    return \array_column($queries, 'sql');
  }

  /**
   * @param list<string> $queries
   * @return list<string>
   */
  private static function loading(string $table, array $queries): array {
    return \array_values(\array_filter(
      $queries,
      static fn (string $sql): bool => \preg_match(\sprintf('/^SELECT (?!version FROM).* FROM ["`]?%s["`]? /', $table), $sql) === 1,
    ));
  }
}
