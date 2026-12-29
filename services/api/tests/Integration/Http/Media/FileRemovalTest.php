<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use Pdo\Sqlite;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Infrastructure\FileSystem\StorageProxy;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Integration\Http\HttpTestCase;

final class FileRemovalTest extends HttpTestCase {
  use DrivesMedia;

  #[Test]
  public function oneImageOfACollectionThatCannotBeDeletedKeepsAllOfThemUntilTheNextTry(): void {
    $this->bootParties();
    $ids = $this->images(5);
    $files = \array_map($this->file(...), $ids);
    $before = \array_map($this->kept(...), $ids, $files);
    $this->database()->executeStatement(
      'CREATE TRIGGER stuck_image BEFORE DELETE ON media WHEN OLD.uuid = '
      . $this->database()->quote($ids[2])
      . " BEGIN SELECT RAISE(ABORT, 'injected image delete failure'); END",
    );

    try {
      self::assertSame(500, $this->removeAll('collection', $ids));
    } finally {
      $this->database()->executeStatement('DROP TRIGGER stuck_image');
    }

    self::assertSame($before, \array_map($this->kept(...), $ids, $files));
    self::assertSame(1, $this->countRowsByColumn('collection', 'uuid', $this->collectionId));
    self::assertSame(0, $this->queued('files'));

    self::assertSame(204, $this->removeAll('collection', $ids), $this->failure());
    self::assertSame(5, $this->queued('files'));
    $this->consume('files');

    foreach ($ids as $index => $id) {
      self::assertSame(self::nothing(), $this->kept($id, $files[$index]));
    }
  }

  #[Test]
  public function oneImageOfABatchThatCannotBeDeletedStaysWholeAndTheOthersAreDeleted(): void {
    $this->bootParties();
    $ids = $this->images(3);
    $files = \array_map($this->file(...), $ids);
    $before = $this->kept($ids[1], $files[1]);
    $this->database()->executeStatement(
      'CREATE TRIGGER stuck_image BEFORE DELETE ON media WHEN OLD.uuid = '
      . $this->database()->quote($ids[1])
      . " BEGIN SELECT RAISE(ABORT, 'injected image delete failure'); END",
    );

    try {
      self::assertSame(200, $this->removeAll('batch', $ids), $this->failure());
    } finally {
      $this->database()->executeStatement('DROP TRIGGER stuck_image');
    }

    self::assertSame([
      'processed' => [$ids[0], $ids[2]],
      'failed' => [['id' => $ids[1], 'reason' => 'failed']],
    ], $this->responsePayload());
    self::assertSame(2, $this->queued('files'));
    $this->consume('files');

    self::assertSame(self::nothing(), $this->kept($ids[0], $files[0]));
    self::assertSame($before, $this->kept($ids[1], $files[1]));
    self::assertSame(self::nothing(), $this->kept($ids[2], $files[2]));

    self::assertSame(200, $this->removeAll('batch', [$ids[1]]), $this->failure());
    $this->consume('files');
    self::assertSame(self::nothing(), $this->kept($ids[1], $files[1]));
  }

  #[Test]
  public function deletingACollectionLeavesTheImagesOfOthersWhole(): void {
    $this->bootParties();
    [$own] = $this->images(1);
    $theirs = $this->uploadImage($this->readerToken, false);
    $this->seedCollectionItem($this->collectionId, $theirs);
    $ownFile = $this->file($own);
    $theirFile = $this->file($theirs);

    self::assertSame(204, $this->removeAll('collection', [$own]), $this->failure());
    $this->consume('files');

    self::assertSame(self::nothing(), $this->kept($own, $ownFile));
    self::assertSame(1, $this->countRowsByColumn('media', 'uuid', $theirs));
    self::assertTrue($this->storage()->images()->has($theirFile));
    self::assertSame(0, $this->countRowsByColumn('collection', 'uuid', $this->collectionId));
  }

  #[Test]
  public function anImageWhoseDeletionIsRefusedByAConsumerStaysWhole(): void {
    $this->bootParties();
    $ids = $this->images(3);
    $files = \array_map($this->file(...), $ids);
    $before = $this->kept($ids[1], $files[1]);
    $this->database()->update('share', ['created_at' => 'broken'], ['resource_id' => $ids[1]]);

    self::assertSame(200, $this->removeAll('batch', $ids), $this->failure());

    self::assertSame([
      'processed' => [$ids[0], $ids[2]],
      'failed' => [['id' => $ids[1], 'reason' => 'failed']],
    ], $this->responsePayload());
    self::assertSame(2, $this->queued('files'));
    $this->consume('files');

    self::assertSame($before, $this->kept($ids[1], $files[1]));
    self::assertSame(self::nothing(), $this->kept($ids[0], $files[0]));
    self::assertSame(self::nothing(), $this->kept($ids[2], $files[2]));
  }

  #[Test]
  public function aDeletionThatIsRolledBackQueuesNoFile(): void {
    $this->bootParties();
    [$id] = $this->images(1);
    $file = $this->file($id);
    $before = $this->kept($id, $file);
    $this->database()->executeStatement("CREATE TRIGGER stuck_image BEFORE DELETE ON resource BEGIN SELECT RAISE(ABORT, 'injected image delete failure'); END");

    try {
      self::assertSame(500, $this->call('DELETE', '/api/media/' . $id, $this->ownerToken));
    } finally {
      $this->database()->executeStatement('DROP TRIGGER stuck_image');
    }

    self::assertSame($before, $this->kept($id, $file));
    self::assertSame(0, $this->queued('files'));
  }

  #[Test]
  #[TestWith(['http'])]
  #[TestWith(['console'])]
  public function aPurgeThatFailsAtItsLastWriteKeepsTheAccountWholeUntilTheNextTry(string $way): void {
    $this->bootParties();
    $ids = $this->images(2);
    $files = \array_map($this->file(...), $ids);
    $before = \array_map($this->kept(...), $ids, $files);
    $this->succeed('PATCH', '/api/user/preferences', $this->ownerToken, ['license.default' => 'cc-by']);
    $this->database()->executeStatement("CREATE TRIGGER stuck_preferences BEFORE DELETE ON user_preferences BEGIN SELECT RAISE(ABORT, 'injected purge failure'); END");

    try {
      self::assertFalse($this->purge($way));
    } finally {
      $this->database()->executeStatement('DROP TRIGGER stuck_preferences');
    }

    self::assertSame($before, \array_map($this->kept(...), $ids, $files));
    self::assertSame(1, $this->countRowsByColumn('collection', 'uuid', $this->collectionId));
    self::assertSame(0, $this->queued('files'));

    self::assertTrue($this->purge($way));
    self::assertSame([self::orphaned(), self::orphaned()], \array_map($this->kept(...), $ids, $files));
    self::assertSame(0, $this->countRowsByColumn('collection', 'uuid', $this->collectionId));
    self::assertSame(2, $this->queued('files'));

    $this->consume('files');

    self::assertSame([self::nothing(), self::nothing()], \array_map($this->kept(...), $ids, $files));
  }

  #[Test]
  public function aFileThatCannotBeRemovedIsTriedAgainLater(): void {
    $this->bootParties();
    [$id] = $this->images(1);
    $file = $this->file($id);
    $this->succeed('DELETE', '/api/media/' . $id, $this->ownerToken);

    $this->breakStorage();
    $this->consume('files');

    self::assertSame(1, $this->queued('files'));

    $this->useEnv([]);
    self::assertSame(self::orphaned(), $this->kept($id, $file));
    $this->hasten('files');
    $this->consume('files');

    self::assertSame(self::nothing(), $this->kept($id, $file));
    self::assertSame(0, $this->queued('files'));
  }

  #[Test]
  public function aFileThatNeverGoesIsParkedAndCanBeRetriedByHand(): void {
    $this->bootParties();
    [$id] = $this->images(1);
    $file = $this->file($id);
    $this->succeed('DELETE', '/api/media/' . $id, $this->ownerToken);
    $this->breakStorage();

    for ($attempt = 0; $this->queued('files') > 0; $attempt++) {
      self::assertLessThan(20, $attempt, 'The removal never reached the failed transport.');
      $this->hasten('files');
      $this->consume('files');
    }

    self::assertSame(11, $attempt);
    self::assertSame(1, $this->queued('files_failed'));

    $this->useEnv([]);
    $this->console([
      'command' => 'messenger:failed:retry',
      'id' => [(string) $this->database()->fetchOne("SELECT id FROM message_queue WHERE queue_name = 'files_failed'")],
      '--transport' => 'files_failed',
      '--force' => true,
      '--no-interaction' => true,
    ]);

    self::assertSame(self::nothing(), $this->kept($id, $file));
    self::assertSame(0, $this->queued('files_failed'));
  }

  #[Test]
  public function aFileThatIsAlreadyGoneIsNoFailure(): void {
    $this->bootParties();
    [$id] = $this->images(1);
    $file = $this->file($id);
    $this->succeed('DELETE', '/api/media/' . $id, $this->ownerToken);
    $this->storage()->images()->delete($file);
    $this->storage()->cache()->purge($file);

    $this->consume('files');

    self::assertSame(0, $this->queued('files'));
    self::assertSame(self::nothing(), $this->kept($id, $file));
  }

  #[Test]
  public function theWorkerTakesTheWriteLockAtOnceForEveryQueue(): void {
    $this->bootParties();
    [$id] = $this->images(1);
    $this->succeed('DELETE', '/api/media/' . $id, $this->ownerToken);
    $this->useEnv([]);
    $native = $this->database()->getNativeConnection();
    self::assertInstanceOf(Sqlite::class, $native);
    $modes = [];
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('images')->willReturnCallback(function () use ($native, &$modes): StoreInterface {
      $modes[] = $native->getAttribute(Sqlite::ATTR_TRANSACTION_MODE);

      return $this->createStub(StoreInterface::class);
    });
    static::getContainer()->set(StorageProxy::class, $storage);

    $this->consume('files');

    self::assertSame([Sqlite::TRANSACTION_MODE_IMMEDIATE], $modes);
    self::assertSame(Sqlite::TRANSACTION_MODE_DEFERRED, $native->getAttribute(Sqlite::ATTR_TRANSACTION_MODE));
  }

  private function breakStorage(): void {
    $this->useEnv([]);
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('images')->willThrowException(new \RuntimeException('injected storage failure'));
    static::getContainer()->set(StorageProxy::class, $storage);
  }

  private function purge(string $way): bool {
    if ($way === 'http') {
      return $this->call('DELETE', '/api/user/' . $this->ownerId, $this->adminToken) === 204;
    }

    $this->useEnv([]);
    self::assertNotNull(self::$kernel);
    $application = new Application(self::$kernel);
    $application->setAutoExit(false);

    return $application->run(
      new ArrayInput(['command' => 'user:purge', 'user' => $this->ownerId, '--force' => true, '--no-interaction' => true]),
      new BufferedOutput(),
    ) === 0;
  }

  /**
   * @return list<string>
   */
  private function images(int $count): array {
    return \array_map(fn (): string => $this->furnished(), \range(1, $count));
  }

  /**
   * @param list<string> $ids
   */
  private function removeAll(string $way, array $ids): int {
    if ($way === 'collection') {
      return $this->call('DELETE', '/api/collections/' . $this->collectionId, $this->ownerToken, ['deleteImages' => true]);
    }

    return $this->call('POST', '/api/media/batch/delete', $this->ownerToken, ['ids' => $ids]);
  }
}
