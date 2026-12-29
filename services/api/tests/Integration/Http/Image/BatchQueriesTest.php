<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\HttpTestCase;

final class BatchQueriesTest extends HttpTestCase {
  use DrivesExplore;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->ownerToken = $this->actor('owner');
    $this->nonOwnerToken = $this->actor('nonOwner');
  }

  #[Test]
  #[TestWith(['tags'])]
  #[TestWith(['collections'])]
  #[TestWith(['publish'])]
  #[TestWith(['hide'])]
  public function theReadsOfABatchDoNotGrowWithItsImages(string $operation): void {
    $this->allowOnlyPublicImages(false);
    $small = self::reads($this->runMixedBatch($operation, 1));
    $large = self::reads($this->runMixedBatch($operation, 10));

    self::assertCount(\count($small), $large, \implode("\n", $large));
  }

  #[Test]
  public function theReadsOfADeletionGrowOnlyWithTheDeletedImagesWhoseSharesItRevokes(): void {
    [$smallShares, $small] = self::shares(self::readsUntilCommit($this->runMixedBatch('delete', 1)));
    [$largeShares, $large] = self::shares(self::readsUntilCommit($this->runMixedBatch('delete', 10)));

    self::assertCount(\count($small), $large, \implode("\n", $large));
    self::assertCount(1, $smallShares);
    self::assertCount(10, $largeShares);
  }

  /**
   * @return list<string>
   */
  private function runMixedBatch(string $operation, int $count): array {
    $own = $this->images($this->ownerToken, $count, $operation === 'hide');
    $theirs = $this->images($this->nonOwnerToken, $count, $operation === 'hide');
    [$path, $change] = $this->change($operation);
    $before = \array_map($this->stateOf(...), $theirs);

    $statements = $this->statementsOf($path, ['ids' => [...$own, ...$theirs], ...$change]);

    self::assertSame([
      'processed' => $own,
      'failed' => \array_map(static fn (string $id): array => ['id' => $id, 'reason' => 'forbidden'], $theirs),
    ], $this->responsePayload());
    self::assertSame($before, \array_map($this->stateOf(...), $theirs));

    return $statements;
  }

  #[Test]
  #[TestWith(['tags'])]
  #[TestWith(['collections'])]
  public function theReadsOfABatchDoNotGrowWithWhatItAddsAndRemoves(string $operation): void {
    $ids = $this->images($this->ownerToken, 2, false);
    $reads = [];

    foreach ([1, 5] as $count) {
      $reads[$count] = self::reads($this->statementsOf('/api/media/batch/' . $operation, [
        'ids' => $ids,
        'add' => $this->targets($operation, $this->ownerToken, $count),
        'remove' => [
          ...$this->targets($operation, $this->ownerToken, $count),
          ...$this->targets($operation, $this->nonOwnerToken, $count),
          ...self::unknown($count),
        ],
      ]));
      self::assertSame(['processed' => $ids, 'failed' => []], $this->responsePayload());
    }

    self::assertCount(\count($reads[1]), $reads[5], \implode("\n", $reads[5]));
  }

  #[Test]
  #[TestWith(['tags'])]
  #[TestWith(['collections'])]
  public function theReadsOfARefusedBatchDoNotGrowWithWhatItAdds(string $operation): void {
    $ids = $this->images($this->ownerToken, 2, false);
    $reads = [];

    foreach ([1, 5] as $count) {
      $reads[$count] = self::reads($this->statementsOf('/api/media/batch/' . $operation, [
        'ids' => $ids,
        'add' => [...$this->targets($operation, $this->nonOwnerToken, $count), ...self::unknown($count)],
      ], 404));
    }

    self::assertCount(\count($reads[1]), $reads[5], \implode("\n", $reads[5]));
  }

  #[Test]
  public function aBatchOfCollectionsLoadsItsImagesAndCollectionsOnce(): void {
    $imageIds = $this->images($this->ownerToken, 10, false);
    $collectionIds = $this->targets('collections', $this->ownerToken, 2);

    $reads = self::reads($this->statementsOf('/api/media/batch/collections', ['ids' => $imageIds, 'add' => $collectionIds]));

    self::assertCount(1, self::loading('media', $reads));
    self::assertCount(1, self::loading('feed', $reads));

    foreach ($imageIds as $imageId) {
      self::assertEqualsCanonicalizing($collectionIds, $this->stateOf($imageId)['feeds']);
    }
  }

  #[Test]
  public function aBatchOfTagsLoadsItsImagesAndTagsOnce(): void {
    $imageIds = $this->images($this->ownerToken, 10, false);
    $tagIds = $this->targets('tags', $this->ownerToken, 2);

    $reads = self::reads($this->statementsOf('/api/media/batch/tags', ['ids' => $imageIds, 'add' => $tagIds]));

    self::assertCount(1, self::loading('media', $reads));
    self::assertCount(1, self::loading('tag', $reads));

    foreach ($imageIds as $imageId) {
      self::assertEqualsCanonicalizing($tagIds, $this->stateOf($imageId)['tags']);
    }
  }

  /**
   * @return array{string, array<string, mixed>}
   */
  private function change(string $operation): array {
    return match ($operation) {
      'publish' => ['/api/media/batch/visibility', ['isPublic' => true]],
      'hide' => ['/api/media/batch/visibility', ['isPublic' => false]],
      'delete' => ['/api/media/batch/delete', []],
      default => ['/api/media/batch/' . $operation, ['add' => $this->targets($operation, $this->ownerToken, 1)]],
    };
  }

  /**
   * @return list<string>
   */
  private function images(string $token, int $count, bool $isPublic): array {
    return \array_map(fn (): string => $this->uploadImage($token, $isPublic), \range(1, $count));
  }

  /**
   * @return list<string>
   */
  private function targets(string $operation, string $token, int $count): array {
    return \array_map(fn (): string => match ($operation) {
      'tags' => $this->createTag($token, 'tag-' . \bin2hex(\random_bytes(4))),
      default => $this->createCollection($token),
    }, \range(1, $count));
  }

  /**
   * @return list<string>
   */
  private static function unknown(int $count): array {
    return \array_map(static fn (int $number): string => \sprintf('5c2d7e19-83a4-4f60-b1d2-%012d', $number), \range(1, $count));
  }

  /**
   * @return array{media: int, tags: list<mixed>, feeds: list<mixed>}
   */
  private function stateOf(string $imageId): array {
    $connection = $this->entityManager()->getConnection();

    return [
      'media' => $this->countRowsByColumn('media', 'uuid', $imageId),
      'tags' => $connection->fetchFirstColumn('SELECT tag_id FROM resource_tag WHERE resource_id = ? ORDER BY tag_id', [$imageId]),
      'feeds' => $connection->fetchFirstColumn('SELECT root_id FROM item WHERE resource_id = ? ORDER BY root_id', [$imageId]),
    ];
  }

  private function entityManager(): EntityManagerInterface {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager;
  }

  /**
   * @param array<string, mixed> $body
   * @return list<string>
   */
  private function statementsOf(string $path, array $body, int $status = 200): array {
    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $this->entityManager()->clear();
    $holder->reset();

    self::assertSame($status, $this->sendJson('POST', $path, $this->ownerToken, $body), (string) $this->client->getResponse()->getContent());

    /** @var list<array{sql: string}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];

    return \array_column($queries, 'sql');
  }

  /**
   * @param list<string> $statements
   * @return list<string>
   */
  private static function reads(array $statements): array {
    return \array_values(\array_filter(
      $statements,
      static fn (string $sql): bool => \str_starts_with($sql, 'SELECT') && !\str_starts_with($sql, 'SELECT version FROM'),
    ));
  }

  /**
   * @param list<string> $statements
   * @return list<string>
   */
  private static function readsUntilCommit(array $statements): array {
    return self::reads(\array_slice($statements, 0, (int) \array_search('"COMMIT"', $statements, true)));
  }

  /**
   * @param list<string> $reads
   * @return array{list<string>, list<string>}
   */
  private static function shares(array $reads): array {
    $shares = self::loading('share', $reads);

    return [$shares, \array_values(\array_diff($reads, $shares))];
  }

  /**
   * @param list<string> $reads
   * @return list<string>
   */
  private static function loading(string $table, array $reads): array {
    return \array_values(\array_filter(
      $reads,
      static fn (string $sql): bool => \preg_match(\sprintf('/^SELECT .* FROM ["`]?%s["`]? /', $table), $sql) === 1,
    ));
  }
}
