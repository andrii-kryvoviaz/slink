<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Concurrency;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

#[Group('sc-1606')]
final class ConcurrentCollectionItemsTest extends ConcurrentRequestTestCase {
  private const array SUCCESS = [200, 201, 204];
  private const array PRESENT = ['batchRemove', 'reorder'];
  private const array DIRECT = ['batchAdd', 'batchRemove'];

  private string $ownerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('collection-race-owner@local.test', 'collectionraceowner', self::PASSWORD);
    $this->ownerToken = $this->login('collectionraceowner', self::PASSWORD);
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function overlappingWrites(): iterable {
    yield 'add overlapping a batch add' => ['add', 'batchAdd'];
    yield 'batch add overlapping an add' => ['batchAdd', 'add'];
    yield 'batch add overlapping a batch add' => ['batchAdd', 'batchAdd'];
    yield 'batch removal overlapping an add' => ['batchRemove', 'add'];
    yield 'add overlapping a batch removal' => ['add', 'batchRemove'];
    yield 'add overlapping a reorder' => ['add', 'reorder'];
    yield 'batch add overlapping a reorder' => ['batchAdd', 'reorder'];
    yield 'reorder overlapping an add' => ['reorder', 'add'];
    yield 'reorder overlapping a batch add' => ['reorder', 'batchAdd'];
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function racingAdds(): iterable {
    yield 'batch add overlapping an add' => ['batchAdd', 'add'];
    yield 'add overlapping a batch add' => ['add', 'batchAdd'];
    yield 'batch add overlapping a batch add' => ['batchAdd', 'batchAdd'];
  }

  private function add(string $collectionId, string $imageId): int {
    return $this->sendJson('POST', \sprintf('/api/feeds/%s/items', $collectionId), $this->ownerToken, ['resourceIds' => [$imageId]]);
  }

  /**
   * @return array{status: int, body: string}
   */
  private function addFromAnotherKernel(string $collectionId, string $imageId): array {
    return $this->requestFromAnotherKernel(
      'POST',
      \sprintf('/api/feeds/%s/items', $collectionId),
      $this->ownerToken,
      ['resourceIds' => [$imageId]],
    );
  }

  private function movePath(string $collectionId, string $feedItemId): string {
    return \sprintf('/api/feeds/%s/items/%s', $collectionId, $feedItemId);
  }

  /**
   * @param array{before?: string, after?: string} $place
   */
  private function move(string $collectionId, string $feedItemId, array $place): int {
    return $this->sendJson('PATCH', $this->movePath($collectionId, $feedItemId), $this->ownerToken, $place);
  }

  /**
   * @param array{before?: string, after?: string} $place
   * @return array{status: int, body: string}
   */
  private function moveFromAnotherKernel(string $collectionId, string $feedItemId, array $place): array {
    return $this->requestFromAnotherKernel('PATCH', $this->movePath($collectionId, $feedItemId), $this->ownerToken, $place);
  }

  /**
   * @param array{add?: list<string>, remove?: list<string>} $change
   */
  private function batch(string $imageId, array $change): int {
    return $this->sendJson('POST', '/api/media/batch/collections', $this->ownerToken, ['ids' => [$imageId], ...$change]);
  }

  /**
   * @param array{add?: list<string>, remove?: list<string>} $change
   * @return array{status: int, body: string}
   */
  private function batchFromAnotherKernel(string $imageId, array $change): array {
    return $this->requestFromAnotherKernel('POST', '/api/media/batch/collections', $this->ownerToken, ['ids' => [$imageId], ...$change]);
  }

  private function beforeTheWriteOf(string $write, \Closure $overlap): void {
    if (\in_array($write, self::DIRECT, true)) {
      $this->beforeTheNextDirectWrite($overlap);

      return;
    }

    if ($write === 'reorder') {
      $this->beforeTheNextTransaction($overlap);

      return;
    }

    $this->beforeTheNextFlush($overlap);
  }

  /**
   * @return array{processed: list<string>, failed: list<array{id: string, reason: string}>}
   */
  private function batchResult(string $body): array {
    /** @var array{data?: array{processed: list<string>, failed: list<array{id: string, reason: string}>}, processed?: list<string>, failed?: list<array{id: string, reason: string}>} $payload */
    $payload = \json_decode($body, true, 512, JSON_THROW_ON_ERROR);

    return $payload['data'] ?? ['processed' => $payload['processed'] ?? [], 'failed' => $payload['failed'] ?? []];
  }

  /**
   * @return list<string>
   */
  private function uploadImages(int $count): array {
    $imageIds = [];

    for ($index = 0; $index < $count; $index++) {
      $imageIds[] = $this->uploadImage($this->ownerToken, false);
    }

    return $imageIds;
  }

  /**
   * @param list<string> $imageIds
   */
  private function addAll(string $collectionId, array $imageIds): void {
    foreach ($imageIds as $imageId) {
      self::assertContains($this->add($collectionId, $imageId), self::SUCCESS, (string) $this->client->getResponse()->getContent());
    }
  }

  /**
   * @return list<array{id: string, resource: array{id: string}, position: float|int}>
   */
  private function feedItems(string $collectionId): array {
    self::assertSame(
      200,
      $this->apiRequest('GET', \sprintf('/api/feeds/%s/items', $collectionId), $this->ownerToken),
      (string) $this->client->getResponse()->getContent(),
    );

    /** @var array{data?: list<array{id: string, resource: array{id: string}, position: float|int}>} $payload */
    $payload = $this->responsePayload();
    $items = $payload['data'] ?? [];
    \usort($items, static fn (array $left, array $right): int => $left['position'] <=> $right['position']);

    return $items;
  }

  /**
   * @return list<string>
   */
  private function listedItemIds(string $collectionId): array {
    return \array_map(static fn (array $item): string => $item['resource']['id'], $this->feedItems($collectionId));
  }

  /**
   * @return array<string, string> feed item id by resource id
   */
  private function feedItemIds(string $collectionId): array {
    $ids = [];

    foreach ($this->feedItems($collectionId) as $item) {
      $ids[$item['resource']['id']] = $item['id'];
    }

    return $ids;
  }

  /**
   * @param list<string> $expected
   */
  private function assertListsExactly(array $expected, string $collectionId): void {
    $listed = $this->listedItemIds($collectionId);
    \sort($expected);
    \sort($listed);

    self::assertSame($expected, $listed);
  }

  /**
   * @param array<string, string> $feedItemIds
   * @return array{status: int, body: string}
   */
  private function performFromAnotherKernel(string $write, string $collectionId, string $imageId, string $anchorId, array $feedItemIds): array {
    return match ($write) {
      'add' => $this->addFromAnotherKernel($collectionId, $imageId),
      'batchAdd' => $this->batchFromAnotherKernel($imageId, ['add' => [$collectionId]]),
      'batchRemove' => $this->batchFromAnotherKernel($imageId, ['remove' => [$collectionId]]),
      'reorder' => $this->moveFromAnotherKernel($collectionId, $feedItemIds[$imageId], ['before' => $feedItemIds[$anchorId]]),
      default => self::fail('Unknown write ' . $write),
    };
  }

  /**
   * @param array<string, string> $feedItemIds
   */
  private function perform(string $write, string $collectionId, string $imageId, string $anchorId, array $feedItemIds): int {
    return match ($write) {
      'add' => $this->add($collectionId, $imageId),
      'batchAdd' => $this->batch($imageId, ['add' => [$collectionId]]),
      'batchRemove' => $this->batch($imageId, ['remove' => [$collectionId]]),
      'reorder' => $this->move($collectionId, $feedItemIds[$imageId], ['before' => $feedItemIds[$anchorId]]),
      default => self::fail('Unknown write ' . $write),
    };
  }

  #[Test]
  public function concurrentAddsOfDifferentImagesIntoOneCollectionAllSucceedAndTheCollectionListsEveryImage(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    [$first, $second, $third] = $this->uploadImages(3);
    $overlapping = [];

    $this->beforeTheNextFlush(function () use (&$overlapping, $collectionId, $second, $third): void {
      foreach ([$second, $third] as $imageId) {
        $overlapping[] = $this->addFromAnotherKernel($collectionId, $imageId);
      }
    });

    $status = $this->add($collectionId, $first);

    foreach ($overlapping as $answer) {
      self::assertContains($answer['status'], self::SUCCESS, $answer['body']);
    }
    self::assertCount(2, $overlapping);
    self::assertContains($status, self::SUCCESS, (string) $this->client->getResponse()->getContent());
    $this->assertListsExactly([$first, $second, $third], $collectionId);
  }

  #[Test]
  public function twoConcurrentAddsOfTheSameImageBothSucceedAndTheCollectionHoldsItOnce(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    [$imageId] = $this->uploadImages(1);
    $overlapping = null;

    $this->beforeTheNextFlush(function () use (&$overlapping, $collectionId, $imageId): void {
      $overlapping = $this->addFromAnotherKernel($collectionId, $imageId);
    });

    $status = $this->add($collectionId, $imageId);
    $body = (string) $this->client->getResponse()->getContent();

    self::assertContains($overlapping['status'] ?? null, self::SUCCESS, $overlapping['body'] ?? '');
    self::assertContains($status, self::SUCCESS, $body);
    self::assertSame(1, $this->countRowsByColumn('item', 'root_id', $collectionId));
    self::assertSame([$imageId], $this->listedItemIds($collectionId));

    $alreadyInCollection = $this->add($collectionId, $imageId);
    self::assertSame($alreadyInCollection, $status, $body);
    self::assertSame(1, $this->countRowsByColumn('item', 'root_id', $collectionId));
  }

  #[Test]
  public function anItemAddedAfterAMoveAppearsAfterEveryMovedItem(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    [$first, $second, $third, $added] = $this->uploadImages(4);
    $this->addAll($collectionId, [$first, $second, $third]);
    $feedItemIds = $this->feedItemIds($collectionId);
    self::assertContains($this->move($collectionId, $feedItemIds[$third], ['after' => $feedItemIds[$first]]), self::SUCCESS, (string) $this->client->getResponse()->getContent());

    self::assertContains($this->add($collectionId, $added), self::SUCCESS, (string) $this->client->getResponse()->getContent());

    self::assertSame([$third, $first, $second, $added], $this->listedItemIds($collectionId));
  }

  #[Test]
  public function anItemAddedWhileAMoveOfTheSameCollectionRunsEndsUpInTheCollection(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    [$first, $second, $added] = $this->uploadImages(3);
    $this->addAll($collectionId, [$first, $second]);
    $feedItemIds = $this->feedItemIds($collectionId);
    $overlapping = null;

    $this->beforeTheNextTransaction(function () use (&$overlapping, $collectionId, $added): void {
      $overlapping = $this->addFromAnotherKernel($collectionId, $added);
    });

    $status = $this->move($collectionId, $feedItemIds[$second], ['before' => $feedItemIds[$first]]);

    self::assertContains($overlapping['status'] ?? null, self::SUCCESS, $overlapping['body'] ?? '');
    self::assertContains($status, self::SUCCESS, (string) $this->client->getResponse()->getContent());
    $this->assertListsExactly([$first, $second, $added], $collectionId);
  }

  #[Test]
  #[DataProvider('overlappingWrites')]
  public function aCollectionWriteOverlappingAnotherCollectionWriteNeverAnswersConflict(string $write, string $overlap): void {
    $collectionId = $this->createCollection($this->ownerToken);
    [$first, $second, $mine, $theirs] = $this->uploadImages(4);
    $this->addAll($collectionId, [$first, $second]);

    if (\in_array($write, self::PRESENT, true)) {
      $this->addAll($collectionId, [$mine]);
    }

    if (\in_array($overlap, self::PRESENT, true)) {
      $this->addAll($collectionId, [$theirs]);
    }

    $feedItemIds = $this->feedItemIds($collectionId);
    $overlapping = null;

    $this->beforeTheWriteOf($write, function () use (&$overlapping, $overlap, $collectionId, $theirs, $second, $feedItemIds): void {
      $overlapping = $this->performFromAnotherKernel($overlap, $collectionId, $theirs, $second, $feedItemIds);
    });

    $status = $this->perform($write, $collectionId, $mine, $first, $feedItemIds);

    self::assertContains($overlapping['status'] ?? null, self::SUCCESS, $overlapping['body'] ?? '');
    self::assertContains($status, self::SUCCESS, (string) $this->client->getResponse()->getContent());

    $expected = [$first, $second];

    if ($write !== 'batchRemove') {
      $expected[] = $mine;
    }

    if ($overlap !== 'batchRemove') {
      $expected[] = $theirs;
    }

    $this->assertListsExactly($expected, $collectionId);
  }

  #[Test]
  public function ofTwoConcurrentMovesOfOneCollectionOneSucceedsTheOtherAnswersConflictAndTheWinningOrderStays(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    [$first, $second, $third] = $this->uploadImages(3);
    $this->addAll($collectionId, [$first, $second, $third]);
    $feedItemIds = $this->feedItemIds($collectionId);
    $winner = null;

    $this->beforeTheNextTransaction(function () use (&$winner, $collectionId, $feedItemIds, $first, $third): void {
      $winner = $this->moveFromAnotherKernel($collectionId, $feedItemIds[$third], ['after' => $feedItemIds[$first]]);
    });

    $status = $this->move($collectionId, $feedItemIds[$second], ['before' => $feedItemIds[$first]]);

    self::assertContains($winner['status'] ?? null, self::SUCCESS, $winner['body'] ?? '');
    self::assertSame(409, $status, (string) $this->client->getResponse()->getContent());
    self::assertSame(['error' => ['title' => 'Conflict', 'message' => 'Conflict']], $this->responsePayload());
    self::assertSame([$third, $first, $second], $this->listedItemIds($collectionId));
  }

  #[Test]
  #[DataProvider('racingAdds')]
  public function anAddRacingAnotherAddOfTheSameImageCountsAsAddedAndKeepsTheRestOfTheBatch(string $write, string $overlap): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $otherCollectionId = $this->createCollection($this->ownerToken);
    [$imageId] = $this->uploadImages(1);
    $overlapping = null;

    $this->beforeTheWriteOf($write, function () use (&$overlapping, $overlap, $imageId, $collectionId): void {
      $overlapping = $this->performFromAnotherKernel($overlap, $collectionId, $imageId, $imageId, []);
    });

    if ($write === 'batchAdd') {
      $status = $this->batch($imageId, ['add' => [$collectionId, $otherCollectionId]]);
    } else {
      $status = $this->add($collectionId, $imageId);
    }

    $body = (string) $this->client->getResponse()->getContent();

    self::assertContains($overlapping['status'] ?? null, self::SUCCESS, $overlapping['body'] ?? '');
    self::assertContains($status, self::SUCCESS, $body);

    if ($write === 'batchAdd') {
      self::assertSame([], $this->batchResult($body)['failed'], $body);
      self::assertSame([$imageId], $this->batchResult($body)['processed'], $body);
      self::assertSame(1, $this->countRowsByColumn('item', 'root_id', $otherCollectionId));
    }

    if ($overlap === 'batchAdd') {
      self::assertSame([], $this->batchResult($overlapping['body'] ?? '')['failed'], $overlapping['body'] ?? '');
    }

    self::assertSame(1, $this->countRowsByColumn('item', 'root_id', $collectionId));
  }

  #[Test]
  public function aBatchRerunAfterARacingAddOfOneImageKeepsEveryImage(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $otherCollectionId = $this->createCollection($this->ownerToken);
    [$other, $raced] = $this->uploadImages(2);
    $overlapping = null;

    $this->beforeTheNextDirectWrite(function () use (&$overlapping, $collectionId, $raced): void {
      $overlapping = $this->addFromAnotherKernel($collectionId, $raced);
    });

    $status = $this->sendJson('POST', '/api/media/batch/collections', $this->ownerToken, [
      'ids' => [$other, $raced],
      'add' => [$collectionId, $otherCollectionId],
    ]);
    $body = (string) $this->client->getResponse()->getContent();

    self::assertContains($overlapping['status'] ?? null, self::SUCCESS, $overlapping['body'] ?? '');
    self::assertContains($status, self::SUCCESS, $body);
    self::assertSame([], $this->batchResult($body)['failed'], $body);
    self::assertSame([$other, $raced], $this->batchResult($body)['processed'], $body);
    self::assertSame(2, $this->countRowsByColumn('item', 'root_id', $collectionId));
    self::assertSame(2, $this->countRowsByColumn('item', 'root_id', $otherCollectionId));
    $this->assertListsExactly([$other, $raced], $collectionId);
    $this->assertListsExactly([$other, $raced], $otherCollectionId);
  }

  #[Test]
  #[TestWith(['add'])]
  #[TestWith(['remove'])]
  public function aChangeOfItemsWaitsWhileAnotherProcessWrites(string $change): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $held = $this->uploadImage($this->ownerToken, false);
    $this->addImageToCollection($this->ownerToken, $collectionId, $held);
    $path = \sprintf('/api/feeds/%s/items', $collectionId);
    [$method, $imageId, $count] = match ($change) {
      'add' => ['POST', $this->uploadImage($this->ownerToken, false), 2],
      default => ['DELETE', $held, 0],
    };

    $writer = $this->writingProcess();
    $status = $this->sendJson($method, $path, $this->ownerToken, ['resourceIds' => [$imageId]]);

    self::assertSame(0, \proc_close($writer));
    self::assertContains($status, self::SUCCESS, (string) $this->client->getResponse()->getContent());
    self::assertSame($count, $this->countRowsByColumn('item', 'root_id', $collectionId));
  }

  /**
   * @return resource
   */
  private function writingProcess(): mixed {
    $path = $this->connection()->getParams()['path'] ?? null;
    self::assertIsString($path);

    $process = \proc_open([\PHP_BINARY, '-r', <<<'PHP'
      $database = new PDO('sqlite:' . $argv[1]);
      $database->exec('BEGIN IMMEDIATE');
      $database->exec('UPDATE resource SET views = views + 1');
      echo 'writing';
      usleep(1_000_000);
      $database->exec('COMMIT');
      PHP, $path], [1 => ['pipe', 'w']], $pipes);
    self::assertIsResource($process);
    self::assertSame('writing', \fread($pipes[1], 7));

    return $process;
  }
}
