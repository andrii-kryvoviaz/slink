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
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\AccessSeams;

final class BatchReassignMediaHandlerTest extends TestCase {
  use AccessSeams;

  private const USER_ID = '123e4567-e89b-12d3-a456-426614174000';
  private const IMAGE_ID_1 = '11111111-1111-1111-1111-111111111111';
  private const IMAGE_ID_2 = '22222222-2222-2222-2222-222222222222';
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
    $imageRepository->method('get')->willReturnCallback(
      fn (ID $id) => match ($id->toString()) {
        self::IMAGE_ID_1 => $image1,
        self::IMAGE_ID_2 => $image2,
        default => throw new \RuntimeException('Unexpected image ID'),
      }
    );
    $imageRepository->expects($this->exactly(2))->method('store');

    $operation = $this->createMock(BatchReassignOperationInterface::class);
    $operation->method('supports')->willReturn(true);
    $operation->expects($this->exactly(2))->method('apply');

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
    $imageRepository->method('get')->willReturn($image);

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
    $imageRepository->method('get')->willReturnCallback(
      fn (ID $id) => match ($id->toString()) {
        self::IMAGE_ID_1 => $image1,
        self::IMAGE_ID_2 => $image2,
        default => throw new \RuntimeException('Unexpected image ID'),
      }
    );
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
  public function itSkipsOperationsThatDoNotSupportCommand(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_1 => ['tagIds' => [self::TAG_ID_1]],
    ]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('get')->willReturn($image);
    $imageRepository->expects($this->once())->method('store');

    $operation = $this->createMock(BatchReassignOperationInterface::class);
    $operation->method('supports')->willReturn(false);
    $operation->expects($this->never())->method('apply');

    $handler = $this->handler($imageRepository, $this->createStub(EntityManagerInterface::class), $this->createStub(ManagerRegistry::class), [$operation]);
    $result = $handler($command, self::USER_ID)->toArray();

    $this->assertSame([self::IMAGE_ID_1], $result['processed']);
    $this->assertEmpty($result['failed']);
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
    $imageRepository->method('get')->willReturn($image);

    $operation = $this->createStub(BatchReassignOperationInterface::class);
    $operation->method('supports')->willReturn(true);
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
  public function itFlushesOncePerImageAndListsOnlyTheImagesThatCommitted(): void {
    $command = new BatchReassignMediaCommand([
      self::IMAGE_ID_1 => ['tagIds' => [self::TAG_ID_1]],
      self::IMAGE_ID_2 => ['tagIds' => [self::TAG_ID_1]],
    ]);

    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('get')->willReturn($image);

    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->method('isOpen')->willReturn(true);
    $entityManager->expects($this->exactly(2))->method('flush')->willReturnOnConsecutiveCalls(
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
    $imageRepository->method('get')->willReturn($image);

    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->method('isOpen')->willReturn(false);
    $entityManager->expects($this->exactly(2))->method('flush')->willReturnOnConsecutiveCalls(
      $this->throwException(new \RuntimeException('Flush failed')),
      null,
    );

    $managerRegistry = $this->createMock(ManagerRegistry::class);
    $managerRegistry->expects($this->once())->method('resetManager');

    $handler = $this->handler($imageRepository, $entityManager, $managerRegistry, []);
    $result = $handler($command, self::USER_ID)->toArray();

    $this->assertSame([self::IMAGE_ID_2], $result['processed']);
    $this->assertSame([self::IMAGE_ID_1], array_column($result['failed'], 'id'));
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
    $imageRepository->method('get')->willReturn($image);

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
    $imageRepository->method('get')->willReturn($image);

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
