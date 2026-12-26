<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Infrastructure\EventConsumer;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Infrastructure\EventConsumer\MediaPurger;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Event\UserWasPurged;

final class MediaPurgerTest extends TestCase {

  #[Test]
  public function itDeletesEveryImageOwnedByPurgedUser(): void {
    $ownerId = ID::generate();

    $firstImageView = $this->createStub(MediaView::class);
    $firstImageView->method('getUuid')->willReturn('11111111-1111-1111-1111-111111111111');

    $secondImageView = $this->createStub(MediaView::class);
    $secondImageView->method('getUuid')->willReturn('22222222-2222-2222-2222-222222222222');

    $imageRepository = $this->createMock(MediaRepositoryInterface::class);
    $imageRepository->expects($this->once())
      ->method('findByUserId')
      ->with($this->callback(fn(ID $id) => $id->toString() === $ownerId->toString()))
      ->willReturn([$firstImageView, $secondImageView]);

    $firstImage = $this->createMock(Media::class);
    $firstImage->expects($this->once())->method('delete');

    $secondImage = $this->createMock(Media::class);
    $secondImage->expects($this->once())->method('delete');

    $imageStore = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageStore->expects($this->exactly(2))
      ->method('get')
      ->willReturnCallback(fn(ID $id) => match ($id->toString()) {
        '11111111-1111-1111-1111-111111111111' => $firstImage,
        '22222222-2222-2222-2222-222222222222' => $secondImage,
        default => self::fail('Unexpected image id'),
      });
    $imageStore->expects($this->exactly(2))->method('store');

    $consumer = new MediaPurger($imageRepository, $imageStore);

    $consumer->handleUserWasPurged(new UserWasPurged($ownerId));
  }
}
