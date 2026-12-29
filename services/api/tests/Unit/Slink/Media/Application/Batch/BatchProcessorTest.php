<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Batch;

use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Slink\Media\Application\Batch\BatchCommandInterface;
use Slink\Media\Application\Batch\BatchOperationInterface;
use Slink\Media\Application\Batch\BatchProcessor;
use Slink\Media\Application\Batch\RefusedException;
use Slink\Media\Application\Command\BatchDeleteMedia\BatchDeleteMediaCommand;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\DataStructures\HashMap;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\Doctrine\UnitOfWork;
use Tests\Support\AccessSeams;

final class BatchProcessorTest extends TestCase {
  use AccessSeams;

  private const USER_ID = '123e4567-e89b-12d3-a456-426614174000';
  private const IMAGE_ID_1 = '11111111-1111-1111-1111-111111111111';
  private const IMAGE_ID_2 = '22222222-2222-2222-2222-222222222222';
  private const IMAGE_ID_3 = '44444444-4444-4444-4444-444444444444';
  private const UNKNOWN_ID = '55555555-5555-5555-5555-555555555555';

  private function batch(
    MediaStoreRepositoryInterface $imageRepository,
    ?EntityManagerInterface $entityManager = null,
    ?ManagerRegistry $managerRegistry = null,
    ?LoggerInterface $logger = null,
  ): BatchProcessor {
    return new BatchProcessor(
      $imageRepository,
      $this->accessOf(self::USER_ID, ResourceAccess::Edit),
      new UnitOfWork(
        $entityManager ?? $this->createStub(EntityManagerInterface::class),
        $managerRegistry ?? $this->createStub(ManagerRegistry::class),
      ),
      $logger ?? $this->createStub(LoggerInterface::class),
    );
  }

  /**
   * @param (\Closure(array<string, Media>): void)|null $apply
   * @return BatchOperationInterface<BatchCommandInterface>
   */
  private function operation(?\Closure $apply = null): BatchOperationInterface {
    $operation = $this->createStub(BatchOperationInterface::class);
    $operation->method('access')->willReturn(ResourceAccess::Edit);

    if ($apply !== null) {
      $operation->method('apply')->willReturnCallback($apply);
    }

    return $operation;
  }

  /**
   * @param array<string, Media> $media
   * @return \Closure(list<string>): HashMap
   */
  private static function found(array $media): \Closure {
    return static fn (array $ids): HashMap => new HashMap(\array_intersect_key($media, \array_flip($ids)));
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itAppliesOperationsToMultipleImages(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1, self::IMAGE_ID_2]);

    $image1 = $this->createStub(Media::class);
    $image1->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $image2 = $this->createStub(Media::class);
    $image2->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image1, self::IMAGE_ID_2 => $image2]));
    $imageRepository->expects($this->exactly(2))->method('store');

    $operation = $this->createMock(BatchOperationInterface::class);
    $operation->method('access')->willReturn(ResourceAccess::Edit);
    $operation->expects($this->once())->method('apply')->with(
      [self::IMAGE_ID_1 => $image1, self::IMAGE_ID_2 => $image2],
      $command,
    );

    $result = $this->batch($imageRepository)->process($command, $operation)->toArray();

    $this->assertSame([self::IMAGE_ID_1, self::IMAGE_ID_2], $result['processed']);
    $this->assertEmpty($result['failed']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itHandlesAccessDenied(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image]));

    $result = $this->batch($imageRepository)->process($command, $this->operation())->toArray();

    $this->assertEmpty($result['processed']);
    $this->assertCount(1, $result['failed']);
    $this->assertSame(self::IMAGE_ID_1, $result['failed'][0]['id']);
    $this->assertSame('forbidden', $result['failed'][0]['reason']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itHandlesMixedResults(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1, self::IMAGE_ID_2]);

    $image1 = $this->createStub(Media::class);
    $image1->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $image2 = $this->createStub(Media::class);
    $image2->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image1, self::IMAGE_ID_2 => $image2]));
    $imageRepository->expects($this->once())->method('store')->with($image1);

    $result = $this->batch($imageRepository)->process($command, $this->operation())->toArray();

    $this->assertSame([self::IMAGE_ID_1], $result['processed']);
    $this->assertCount(1, $result['failed']);
    $this->assertSame(self::IMAGE_ID_2, $result['failed'][0]['id']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itRecordsFailureWhenOperationThrowsException(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image]));

    $error = new \RuntimeException('Operation failed');
    $operation = $this->operation(static fn () => throw $error);

    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->once())->method('error')->with(
      $this->isString(),
      ['id' => self::IMAGE_ID_1, 'exception' => $error],
    );

    $result = $this->batch($imageRepository, logger: $logger)->process($command, $operation)->toArray();

    $this->assertEmpty($result['processed']);
    $this->assertCount(1, $result['failed']);
    $this->assertSame(self::IMAGE_ID_1, $result['failed'][0]['id']);
    $this->assertSame('failed', $result['failed'][0]['reason']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itCommitsImageByImageAfterAFailedBatchAndListsOnlyTheImagesThatCommitted(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1, self::IMAGE_ID_2]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image, self::IMAGE_ID_2 => $image]));

    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->expects($this->exactly(3))->method('wrapInTransaction')->willReturnOnConsecutiveCalls(
      $this->throwException(new \RuntimeException('Commit failed')),
      $this->throwException(new \RuntimeException('Commit failed')),
      null,
    );

    $managerRegistry = $this->createMock(ManagerRegistry::class);
    $managerRegistry->expects($this->exactly(2))->method('resetManager');

    $result = $this->batch($imageRepository, $entityManager, $managerRegistry)->process($command, $this->operation())->toArray();

    $this->assertSame([self::IMAGE_ID_2], $result['processed']);
    $this->assertSame([self::IMAGE_ID_1], array_column($result['failed'], 'id'));
    $this->assertSame('failed', $result['failed'][0]['reason']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itCommitsAWholeBatchOnce(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1, self::IMAGE_ID_2]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->expects($this->once())->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image, self::IMAGE_ID_2 => $image]));

    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->expects($this->once())->method('wrapInTransaction');

    $this->assertSame(
      ['processed' => [self::IMAGE_ID_1, self::IMAGE_ID_2], 'failed' => []],
      $this->batch($imageRepository, $entityManager)->process($command, $this->operation())->toArray(),
    );
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itKeepsTheOrderOfTheRequestAfterAFailedBatch(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_2, self::UNKNOWN_ID, self::IMAGE_ID_1, self::IMAGE_ID_3]);

    $own = $this->createStub(Media::class);
    $own->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));
    $broken = $this->createStub(Media::class);
    $broken->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));
    $theirs = $this->createStub(Media::class);
    $theirs->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([
      self::IMAGE_ID_1 => $theirs,
      self::IMAGE_ID_2 => $broken,
      self::IMAGE_ID_3 => $own,
    ]));
    $brokenId = spl_object_id($broken);
    $imageRepository->method('store')->willReturnCallback(static function (Media $media) use ($brokenId): void {
      if (spl_object_id($media) === $brokenId) {
        throw new \RuntimeException('Store failed');
      }
    });

    $this->assertSame([
      'processed' => [self::IMAGE_ID_3],
      'failed' => [
        ['id' => self::IMAGE_ID_2, 'reason' => 'failed'],
        ['id' => self::UNKNOWN_ID, 'reason' => 'not_found'],
        ['id' => self::IMAGE_ID_1, 'reason' => 'forbidden'],
      ],
    ], $this->batch($imageRepository)->process($command, $this->operation())->toArray());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itLetsAnOptimisticLockConflictEndTheBatch(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1, self::IMAGE_ID_2]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image, self::IMAGE_ID_2 => $image]));

    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->expects($this->once())->method('wrapInTransaction')->willThrowException(new OptimisticLockException('Conflict', null));

    $this->expectException(OptimisticLockException::class);

    $this->batch($imageRepository, $entityManager)->process($command, $this->operation());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itLetsAUniqueConflictEndTheBatchSoTheBusCanRerunIt(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1, self::IMAGE_ID_2]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image, self::IMAGE_ID_2 => $image]));

    $conflict = new UniqueConstraintViolationException(new class('duplicate key') extends AbstractException {}, null);

    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->expects($this->once())->method('wrapInTransaction')->willThrowException($conflict);

    $managerRegistry = $this->createMock(ManagerRegistry::class);
    $managerRegistry->expects($this->never())->method('resetManager');

    $this->expectExceptionObject($conflict);

    $this->batch($imageRepository, $entityManager, $managerRegistry)->process($command, $this->operation());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itEndsTheBatchWithTheCauseOfARefusalWithoutTryingImageByImage(): void {
    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->expects($this->once())->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image, self::IMAGE_ID_2 => $image]));
    $imageRepository->expects($this->never())->method('store');

    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->never())->method('error');

    $cause = new NotFoundException();

    $this->expectExceptionObject($cause);

    $this->batch($imageRepository, logger: $logger)->process(
      new BatchDeleteMediaCommand([self::IMAGE_ID_1, self::IMAGE_ID_2]),
      $this->operation(static fn () => throw new RefusedException($cause)),
    );
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itTakesARepeatedIdOnce(): void {
    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image]));
    $imageRepository->expects($this->once())->method('store')->with($image);

    $this->assertSame(
      ['processed' => [self::IMAGE_ID_1], 'failed' => []],
      $this->batch($imageRepository)->process(
        new BatchDeleteMediaCommand([self::IMAGE_ID_1, self::IMAGE_ID_1]),
        $this->operation(),
      )->toArray(),
    );
  }
}
