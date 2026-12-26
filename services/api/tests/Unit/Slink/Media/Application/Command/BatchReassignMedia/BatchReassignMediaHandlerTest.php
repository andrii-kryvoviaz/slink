<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Command\BatchReassignMedia;

use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Slink\Media\Application\Command\BatchReassignMedia\BatchReassignMediaCommand;
use Slink\Media\Application\Command\BatchReassignMedia\BatchReassignMediaHandler;
use Slink\Media\Application\Command\BatchReassignMedia\Operation\BatchReassignOperationInterface;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\DataStructures\HashMap;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\AccessSeams;

final class BatchReassignMediaHandlerTest extends TestCase {
  use AccessSeams;

  private const USER_ID = '123e4567-e89b-12d3-a456-426614174000';
  private const IMAGE_ID_1 = '11111111-1111-1111-1111-111111111111';
  private const IMAGE_ID_2 = '22222222-2222-2222-2222-222222222222';
  private const IMAGE_ID_3 = '44444444-4444-4444-4444-444444444444';
  private const UNKNOWN_ID = '55555555-5555-5555-5555-555555555555';
  private const TAG_ID_1 = '33333333-3333-3333-3333-333333333333';

  /**
   * @param iterable<BatchReassignOperationInterface> $operations
   */
  private function handler(
    MediaStoreRepositoryInterface $imageRepository,
    EntityManagerInterface $entityManager,
    ManagerRegistry $managerRegistry,
    iterable $operations,
    ?LoggerInterface $logger = null,
  ): BatchReassignMediaHandler {
    return new BatchReassignMediaHandler(
      $imageRepository,
      $entityManager,
      $managerRegistry,
      $operations,
      $this->accessOf(self::USER_ID, ResourceAccess::Edit),
      $logger ?? $this->createStub(LoggerInterface::class),
    );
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
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_1 => ['tagIds' => [self::TAG_ID_1]],
      self::IMAGE_ID_2 => ['tagIds' => [self::TAG_ID_1]],
    ]);

    $image1 = $this->createStub(Media::class);
    $image1->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $image2 = $this->createStub(Media::class);
    $image2->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image1, self::IMAGE_ID_2 => $image2]));
    $imageRepository->expects($this->exactly(2))->method('store');

    $operation = $this->createMock(BatchReassignOperationInterface::class);
    $operation->expects($this->once())->method('apply')->with(
      $command,
      [self::IMAGE_ID_1 => $image1, self::IMAGE_ID_2 => $image2],
      ID::fromString(self::USER_ID),
    );

    $handler = $this->handler($imageRepository, $this->createStub(EntityManagerInterface::class), $this->createStub(ManagerRegistry::class), [$operation]);
    $result = $handler($command, self::USER_ID)->toArray();

    $this->assertSame([self::IMAGE_ID_1, self::IMAGE_ID_2], $result['processed']);
    $this->assertEmpty($result['failed']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itHandlesAccessDenied(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_1 => ['tagIds' => [self::TAG_ID_1]],
    ]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image]));

    $handler = $this->handler($imageRepository, $this->createStub(EntityManagerInterface::class), $this->createStub(ManagerRegistry::class), []);
    $result = $handler($command, self::USER_ID)->toArray();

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
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_1 => ['tagIds' => [self::TAG_ID_1]],
      self::IMAGE_ID_2 => ['tagIds' => [self::TAG_ID_1]],
    ]);

    $image1 = $this->createStub(Media::class);
    $image1->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $image2 = $this->createStub(Media::class);
    $image2->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image1, self::IMAGE_ID_2 => $image2]));
    $imageRepository->expects($this->once())->method('store')->with($image1);

    $handler = $this->handler($imageRepository, $this->createStub(EntityManagerInterface::class), $this->createStub(ManagerRegistry::class), []);
    $result = $handler($command, self::USER_ID)->toArray();

    $this->assertSame([self::IMAGE_ID_1], $result['processed']);
    $this->assertCount(1, $result['failed']);
    $this->assertSame(self::IMAGE_ID_2, $result['failed'][0]['id']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itRecordsFailureWhenOperationThrowsException(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_1 => ['tagIds' => [self::TAG_ID_1]],
    ]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image]));

    $operation = $this->createStub(BatchReassignOperationInterface::class);
    $error = new \RuntimeException('Operation failed');
    $operation->method('apply')->willThrowException($error);

    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->once())->method('error')->with(
      $this->isString(),
      ['id' => self::IMAGE_ID_1, 'exception' => $error],
    );

    $handler = $this->handler($imageRepository, $this->createStub(EntityManagerInterface::class), $this->createStub(ManagerRegistry::class), [$operation], $logger);
    $result = $handler($command, self::USER_ID)->toArray();

    $this->assertEmpty($result['processed']);
    $this->assertCount(1, $result['failed']);
    $this->assertSame(self::IMAGE_ID_1, $result['failed'][0]['id']);
    $this->assertSame('failed', $result['failed'][0]['reason']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itFlushesImageByImageAfterAFailedBatchAndListsOnlyTheImagesThatCommitted(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_1 => ['tagIds' => [self::TAG_ID_1]],
      self::IMAGE_ID_2 => ['tagIds' => [self::TAG_ID_1]],
    ]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image, self::IMAGE_ID_2 => $image]));

    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->method('isOpen')->willReturn(true);
    $entityManager->expects($this->exactly(3))->method('flush')->willReturnOnConsecutiveCalls(
      $this->throwException(new \RuntimeException('Flush failed')),
      $this->throwException(new \RuntimeException('Flush failed')),
      null,
    );

    $managerRegistry = $this->createMock(ManagerRegistry::class);
    $managerRegistry->expects($this->never())->method('resetManager');

    $handler = $this->handler($imageRepository, $entityManager, $managerRegistry, []);
    $result = $handler($command, self::USER_ID)->toArray();

    $this->assertSame([self::IMAGE_ID_2], $result['processed']);
    $this->assertSame([self::IMAGE_ID_1], array_column($result['failed'], 'id'));
    $this->assertSame('failed', $result['failed'][0]['reason']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itResetsAClosedEntityManagerSoTheRemainingImagesProceed(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_1 => ['tagIds' => [self::TAG_ID_1]],
      self::IMAGE_ID_2 => ['tagIds' => [self::TAG_ID_1]],
    ]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image, self::IMAGE_ID_2 => $image]));

    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->method('isOpen')->willReturn(false);
    $entityManager->expects($this->exactly(3))->method('flush')->willReturnOnConsecutiveCalls(
      $this->throwException(new \RuntimeException('Flush failed')),
      $this->throwException(new \RuntimeException('Flush failed')),
      null,
    );

    $managerRegistry = $this->createMock(ManagerRegistry::class);
    $managerRegistry->expects($this->exactly(2))->method('resetManager');

    $handler = $this->handler($imageRepository, $entityManager, $managerRegistry, []);
    $result = $handler($command, self::USER_ID)->toArray();

    $this->assertSame([self::IMAGE_ID_2], $result['processed']);
    $this->assertSame([self::IMAGE_ID_1], array_column($result['failed'], 'id'));
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itFlushesAWholeBatchOnce(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_1 => ['tagIds' => [self::TAG_ID_1]],
      self::IMAGE_ID_2 => ['tagIds' => [self::TAG_ID_1]],
    ]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->expects($this->once())->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image, self::IMAGE_ID_2 => $image]));

    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->expects($this->once())->method('flush');

    $handler = $this->handler($imageRepository, $entityManager, $this->createStub(ManagerRegistry::class), []);

    $this->assertSame(
      ['processed' => [self::IMAGE_ID_1, self::IMAGE_ID_2], 'failed' => []],
      $handler($command, self::USER_ID)->toArray(),
    );
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itKeepsTheOrderOfTheRequestAfterAFailedBatch(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_2 => [],
      self::UNKNOWN_ID => [],
      self::IMAGE_ID_1 => [],
      self::IMAGE_ID_3 => [],
    ]);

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

    $handler = $this->handler($imageRepository, $this->createStub(EntityManagerInterface::class), $this->createStub(ManagerRegistry::class), []);

    $this->assertSame([
      'processed' => [self::IMAGE_ID_3],
      'failed' => [
        ['id' => self::IMAGE_ID_2, 'reason' => 'failed'],
        ['id' => self::UNKNOWN_ID, 'reason' => 'not_found'],
        ['id' => self::IMAGE_ID_1, 'reason' => 'forbidden'],
      ],
    ], $handler($command, self::USER_ID)->toArray());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itLetsAnOptimisticLockConflictEndTheBatch(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_1 => ['tagIds' => [self::TAG_ID_1]],
      self::IMAGE_ID_2 => ['tagIds' => [self::TAG_ID_1]],
    ]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image, self::IMAGE_ID_2 => $image]));

    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->expects($this->once())->method('flush')->willThrowException(new OptimisticLockException('Conflict', null));

    $handler = $this->handler($imageRepository, $entityManager, $this->createStub(ManagerRegistry::class), []);

    $this->expectException(OptimisticLockException::class);

    $handler($command, self::USER_ID);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itLetsAUniqueConflictEndTheBatchSoTheBusCanRerunIt(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_1 => ['tagIds' => [self::TAG_ID_1]],
      self::IMAGE_ID_2 => ['tagIds' => [self::TAG_ID_1]],
    ]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturnCallback(self::found([self::IMAGE_ID_1 => $image, self::IMAGE_ID_2 => $image]));

    $conflict = new UniqueConstraintViolationException(new class('duplicate key') extends AbstractException {}, null);

    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->expects($this->once())->method('flush')->willThrowException($conflict);

    $managerRegistry = $this->createMock(ManagerRegistry::class);
    $managerRegistry->expects($this->never())->method('resetManager');

    $handler = $this->handler($imageRepository, $entityManager, $managerRegistry, []);

    $this->expectExceptionObject($conflict);

    $handler($command, self::USER_ID);
  }
}
