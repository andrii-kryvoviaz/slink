<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Command\BatchDeleteMedia;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Slink\Media\Application\Command\BatchDeleteMedia\BatchDeleteMediaCommand;
use Slink\Media\Application\Command\BatchDeleteMedia\BatchDeleteMediaHandler;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\AccessSeams;

final class BatchDeleteMediaHandlerTest extends TestCase {
  use AccessSeams;

  private const USER_ID = '123e4567-e89b-12d3-a456-426614174000';
  private const IMAGE_ID_1 = '11111111-1111-1111-1111-111111111111';
  private const IMAGE_ID_2 = '22222222-2222-2222-2222-222222222222';

  private function handler(MediaStoreRepositoryInterface $imageRepository, ?LoggerInterface $logger = null): BatchDeleteMediaHandler {
    return new BatchDeleteMediaHandler(
      $imageRepository,
      $this->accessOf(self::USER_ID, ResourceAccess::Delete),
      $logger ?? $this->createStub(LoggerInterface::class),
    );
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
    $imageRepository->method('get')->willReturnCallback(
      fn (ID $id) => match ($id->toString()) {
        self::IMAGE_ID_1 => $image1,
        self::IMAGE_ID_2 => $image2,
        default => throw new \RuntimeException('Unexpected image ID'),
      }
    );
    $imageRepository->expects($this->exactly(2))->method('store');

    $handler = $this->handler($imageRepository);
    $outcome = $handler($command, self::USER_ID);

    $this->assertInstanceOf(Outcome::class, $outcome);
    $result = $outcome->toArray();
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
    $imageRepository->method('get')->willReturn($image);
    $imageRepository->expects($this->once())->method('store')->with($image);

    $handler = $this->handler($imageRepository);
    $result = $handler($command, self::USER_ID)->toArray();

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

    $image2 = $this->createStub(Media::class);
    $image2->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::fromString(self::USER_ID)));
    $image2->method('delete')->willThrowException(new NotFoundException());

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('get')->willReturnCallback(
      fn (ID $id) => match ($id->toString()) {
        self::IMAGE_ID_1 => $image1,
        self::IMAGE_ID_2 => $image2,
        default => throw new \RuntimeException('Unexpected image ID'),
      }
    );
    $imageRepository->expects($this->once())->method('store')->with($image1);

    $handler = $this->handler($imageRepository);
    $result = $handler($command, self::USER_ID)->toArray();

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
    $imageRepository->method('get')->willReturnCallback(
      fn (ID $id) => match ($id->toString()) {
        self::IMAGE_ID_1 => $image1,
        self::IMAGE_ID_2 => $image2,
        default => throw new \RuntimeException('Unexpected image ID'),
      }
    );
    $imageRepository->expects($this->once())->method('store')->with($image1);

    $handler = $this->handler($imageRepository);
    $result = $handler($command, self::USER_ID)->toArray();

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
    $error = new \RuntimeException('Database error');
    $imageRepository->method('get')->willThrowException($error);

    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->once())->method('error')->with(
      $this->isString(),
      ['id' => self::IMAGE_ID_1, 'exception' => $error],
    );

    $handler = $this->handler($imageRepository, $logger);
    $result = $handler($command, self::USER_ID)->toArray();

    $this->assertEmpty($result['processed']);
    $this->assertCount(1, $result['failed']);
    $this->assertEquals(self::IMAGE_ID_1, $result['failed'][0]['id']);
    $this->assertEquals('failed', $result['failed'][0]['reason']);
  }

  #[Test]
  public function itReturnsCorrectArrayStructure(): void {
    $command = new BatchDeleteMediaCommand([], false);

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);

    $handler = $this->handler($imageRepository);
    $array = $handler($command, self::USER_ID)->toArray();
    $this->assertArrayHasKey('processed', $array);
    $this->assertArrayHasKey('failed', $array);
  }
}
