<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Command\UpdateMedia;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Command\UpdateMedia\UpdateMediaCommand;
use Slink\Media\Application\Command\UpdateMedia\UpdateMediaHandler;
use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Tests\Support\MemoryProvider;

#[Group('sc-1179')]
final class UpdateMediaHandlerTest extends TestCase {

  /**
   * @throws Exception
   * @throws NotFoundException
   */
  #[Test]
  public function itHandlesUpdateMediaCommand(): void {
    $command = new UpdateMediaCommand('New Description');

    $image = $this->createMock(Media::class);
    $attributes = $this->createStub(MediaAttributes::class);
    $image->method('getAttributes')->willReturn($attributes);
    $image->method('aggregateRootId')->willReturn(ID::generate());
    $image->expects($this->once())->method('updateAttributes');

    $imageRepository = $this->createMock(MediaStoreRepositoryInterface::class);
    $imageRepository->method('get')->willReturn($image);
    $imageRepository->expects($this->once())->method('store')->with($image);

    $configurationProvider = new MemoryProvider();

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(true);

    $handler = new UpdateMediaHandler($configurationProvider, $imageRepository, $access);
    $handler($command, '123');
  }

  #[Test]
  public function itThrowsAccessDeniedForDifferentUser(): void {
    $this->expectException(ForbiddenException::class);

    $command = new UpdateMediaCommand('New Description');

    $image = $this->createStub(Media::class);

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('get')->willReturn($image);

    $configurationProvider = new MemoryProvider();

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(false);

    $handler = new UpdateMediaHandler($configurationProvider, $imageRepository, $access);
    $handler($command, '123');
  }

  #[Test]
  public function aModeratorSetsTheLicense(): void {
    $image = $this->createMock(Media::class);
    $image->method('getAttributes')->willReturn($this->createStub(MediaAttributes::class));
    $image->expects($this->once())->method('updateLicense')->with(License::CC_BY);

    $imageRepository = $this->createStub(MediaStoreRepositoryInterface::class);
    $imageRepository->method('get')->willReturn($image);

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturnCallback(
      static fn (mixed $attribute): bool => $attribute === ResourceAccess::Moderate,
    );

    $handler = new UpdateMediaHandler(new MemoryProvider(['media.enableLicensing' => true]), $imageRepository, $access);
    $handler(new UpdateMediaCommand(null, 'cc-by'), '123', ResourceAccess::Moderate);
  }
}
