<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Command\DeleteMedia;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Command\DeleteMedia\DeleteMediaCommand;
use Slink\Media\Application\Command\DeleteMedia\DeleteMediaHandler;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[Group('sc-1179')]
final class DeleteMediaHandlerTest extends TestCase {
  /**
   * @throws Exception
   * @throws NotFoundException
   */
  #[Test]
  public function itHandlesDeleteMediaCommand(): void {
    $command = new DeleteMediaCommand(false);

    $image = $this->createMock(Media::class);
    $image->expects($this->once())->method('delete')->with(false);

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('get')->willReturn($image);
    $imageRepository->expects($this->once())->method('store')->with($image);

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(true);

    $handler = new DeleteMediaHandler($imageRepository, $access);
    $handler($command, '123');
  }

  #[Test]
  public function itHandlesDeleteMediaCommandWithPreserveOnDisk(): void {
    $command = new DeleteMediaCommand(true);

    $image = $this->createMock(Media::class);
    $image->expects($this->once())->method('delete')->with(true);

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('get')->willReturn($image);
    $imageRepository->expects($this->once())->method('store')->with($image);

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(true);

    $handler = new DeleteMediaHandler($imageRepository, $access);
    $handler($command, '123');
  }

  #[Test]
  public function itThrowsNotFoundExceptionForNonExistentImage(): void {
    $this->expectException(NotFoundException::class);

    $command = new DeleteMediaCommand(false);

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('get')->willThrowException(new NotFoundException());

    $access = $this->createStub(AuthorizationCheckerInterface::class);

    $handler = new DeleteMediaHandler($imageRepository, $access);
    $handler($command, '123');
  }

  #[Test]
  public function itThrowsAccessDeniedForDifferentUser(): void {
    $this->expectException(ForbiddenException::class);

    $command = new DeleteMediaCommand(false);

    $image = $this->createStub(Media::class);

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('get')->willReturn($image);

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(false);

    $handler = new DeleteMediaHandler($imageRepository, $access);
    $handler($command, '123');
  }
}
