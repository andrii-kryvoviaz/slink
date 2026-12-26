<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Command\UpdateImage;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Command\UpdateImage\UpdateImageCommand;
use Slink\Image\Application\Command\UpdateImage\UpdateImageHandler;
use Slink\Image\Domain\Image;
use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Tests\Support\MemoryProvider;

#[Group('sc-1179')]
final class UpdateImageHandlerTest extends TestCase {

  /**
   * @throws Exception
   * @throws NotFoundException
   */
  #[Test]
  public function itHandlesUpdateImageCommand(): void {
    $userId = '123e4567-e89b-12d3-a456-426614174000';
    $command = new UpdateImageCommand('New Description');

    $user = $this->createStub(JwtUser::class);
    $user->method('getIdentifier')->willReturn($userId);

    $imageUserId = ID::fromString($userId);
    $image = $this->createMock(Image::class);
    $attributes = $this->createStub(ImageAttributes::class);
    $image->method('getAttributes')->willReturn($attributes);
    $image->method('getUserId')->willReturn($imageUserId);
    $image->method('aggregateRootId')->willReturn(ID::generate());
    $image->expects($this->once())->method('updateAttributes');

    $imageRepository = $this->createMock(ImageStoreRepositoryInterface::class);
    $imageRepository->method('get')->willReturn($image);
    $imageRepository->expects($this->once())->method('store')->with($image);

    $configurationProvider = new MemoryProvider();

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(true);

    $handler = new UpdateImageHandler($configurationProvider, $imageRepository, $access);
    $handler($command, $user, '123');
  }

  #[Test]
  public function itThrowsAccessDeniedForDifferentUser(): void {
    $this->expectException(ForbiddenException::class);

    $userId = '123e4567-e89b-12d3-a456-426614174000';
    $differentUserId = '987e6543-e21b-34c5-b654-321098765432';
    $command = new UpdateImageCommand('New Description');

    $user = $this->createStub(JwtUser::class);
    $user->method('getIdentifier')->willReturn($userId);

    $imageUserId = ID::fromString($differentUserId);
    $image = $this->createStub(Image::class);
    $image->method('getUserId')->willReturn($imageUserId);

    $imageRepository = $this->createStub(ImageStoreRepositoryInterface::class);
    $imageRepository->method('get')->willReturn($image);

    $configurationProvider = new MemoryProvider();

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(false);

    $handler = new UpdateImageHandler($configurationProvider, $imageRepository, $access);
    $handler($command, $user, '123');
  }
}
