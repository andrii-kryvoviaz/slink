<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Command\BatchDeleteMedia;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Slink\Media\Application\Batch\BatchProcessor;
use Slink\Media\Application\Command\BatchDeleteMedia\BatchDeleteMediaCommand;
use Slink\Media\Application\Command\BatchDeleteMedia\BatchDeleteMediaOperation;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Domain\DataStructures\HashMap;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\Doctrine\UnitOfWork;
use Tests\Support\AccessSeams;

final class BatchDeleteMediaOperationTest extends TestCase {
  use AccessSeams;

  private const USER_ID = '123e4567-e89b-12d3-a456-426614174000';
  private const IMAGE_ID_1 = '11111111-1111-1111-1111-111111111111';
  private const IMAGE_ID_2 = '22222222-2222-2222-2222-222222222222';

  private function process(
    BatchDeleteMediaCommand $command,
    MediaStoreRepositoryInterface $imageRepository,
    ?LoggerInterface $logger = null,
    ?ManagerRegistry $managerRegistry = null,
  ): Outcome {
    $entityManager = $this->createStub(EntityManagerInterface::class);
    $batch = new BatchProcessor(
      $imageRepository,
      $this->accessOf(self::USER_ID, ResourceAccess::Delete),
      new UnitOfWork($entityManager, $managerRegistry ?? $this->createStub(ManagerRegistry::class)),
      $logger ?? $this->createStub(LoggerInterface::class),
    );

    return $batch->process($command, new BatchDeleteMediaOperation());
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itDeletesMultipleImagesSuccessfully(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1, self::IMAGE_ID_2], false);

    $image1 = $this->createMock(Media::class);
    $image1->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));
    $image1->expects($this->once())->method('delete')->with(false);

    $image2 = $this->createMock(Media::class);
    $image2->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));
    $image2->expects($this->once())->method('delete')->with(false);

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturn(new HashMap([self::IMAGE_ID_1 => $image1, self::IMAGE_ID_2 => $image2]));
    $imageRepository->expects($this->exactly(2))->method('store');

    $result = $this->process($command, $imageRepository)->toArray();
    $this->assertCount(2, $result['processed']);
    $this->assertContains(self::IMAGE_ID_1, $result['processed']);
    $this->assertContains(self::IMAGE_ID_2, $result['processed']);
    $this->assertEmpty($result['failed']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itDeletesImagesWithPreserveOnDisk(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1], true);

    $image = $this->createMock(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));
    $image->expects($this->once())->method('delete')->with(true);

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturn(new HashMap([self::IMAGE_ID_1 => $image]));
    $imageRepository->expects($this->once())->method('store')->with($image);

    $result = $this->process($command, $imageRepository)->toArray();

    $this->assertCount(1, $result['processed']);
    $this->assertEmpty($result['failed']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itHandlesMixedResultsWithNotFoundImages(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1, self::IMAGE_ID_2], false);

    $image1 = $this->createMock(Media::class);
    $image1->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));
    $image1->expects($this->once())->method('delete')->with(false);

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturn(new HashMap([self::IMAGE_ID_1 => $image1]));
    $imageRepository->expects($this->once())->method('store')->with($image1);

    $result = $this->process($command, $imageRepository)->toArray();

    $this->assertCount(1, $result['processed']);
    $this->assertContains(self::IMAGE_ID_1, $result['processed']);
    $this->assertCount(1, $result['failed']);
    $this->assertEquals(self::IMAGE_ID_2, $result['failed'][0]['id']);
    $this->assertEquals('not_found', $result['failed'][0]['reason']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itHandlesAccessDeniedForDifferentUser(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1, self::IMAGE_ID_2], false);

    $image1 = $this->createMock(Media::class);
    $image1->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));
    $image1->expects($this->once())->method('delete')->with(false);

    $image2 = $this->createMock(Media::class);
    $image2->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));
    $image2->expects($this->never())->method('delete');

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('getByIds')->willReturn(new HashMap([self::IMAGE_ID_1 => $image1, self::IMAGE_ID_2 => $image2]));
    $imageRepository->expects($this->once())->method('store')->with($image1);

    $result = $this->process($command, $imageRepository)->toArray();

    $this->assertCount(1, $result['processed']);
    $this->assertContains(self::IMAGE_ID_1, $result['processed']);
    $this->assertCount(1, $result['failed']);
    $this->assertEquals(self::IMAGE_ID_2, $result['failed'][0]['id']);
    $this->assertEquals('forbidden', $result['failed'][0]['reason']);
  }

  /**
   * @throws Exception
   */
  #[Test]
  public function itHandlesExceptionDuringProcessing(): void {
    $command = new BatchDeleteMediaCommand([self::IMAGE_ID_1], false);

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $image = $this->createStub(Media::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));
    $error = new \RuntimeException('Database error');
    $imageRepository->method('getByIds')->willReturn(new HashMap([self::IMAGE_ID_1 => $image]));
    $imageRepository->method('store')->willThrowException($error);

    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->once())->method('error')->with(
      $this->isString(),
      ['id' => self::IMAGE_ID_1, 'exception' => $error],
    );
    $managerRegistry = $this->createMock(ManagerRegistry::class);
    $managerRegistry->expects($this->exactly(2))->method('resetManager');

    $result = $this->process($command, $imageRepository, $logger, $managerRegistry)->toArray();

    $this->assertEmpty($result['processed']);
    $this->assertCount(1, $result['failed']);
    $this->assertEquals(self::IMAGE_ID_1, $result['failed'][0]['id']);
    $this->assertEquals('failed', $result['failed'][0]['reason']);
  }

  #[Test]
  public function itReturnsCorrectArrayStructure(): void {
    $command = new BatchDeleteMediaCommand([], false);

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);

    $array = $this->process($command, $imageRepository)->toArray();
    $this->assertArrayHasKey('processed', $array);
    $this->assertArrayHasKey('failed', $array);
  }
}
