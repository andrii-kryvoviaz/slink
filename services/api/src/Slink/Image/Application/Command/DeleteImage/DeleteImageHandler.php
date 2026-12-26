<?php

declare(strict_types=1);

namespace Slink\Image\Application\Command\DeleteImage;

use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class DeleteImageHandler implements CommandHandlerInterface {
  public function __construct(
    private ImageStoreRepositoryInterface $imageRepository,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(
    DeleteImageCommand $command,
    string $userId,
    string $id
  ): void {
    $image = $this->imageRepository->get(ID::fromString($id));

    if (!$this->access->isGranted(ResourceAccess::Delete, $image->resource())) {
      throw new ForbiddenException();
    }

    $image->delete(ID::fromString($userId), $command->preserveOnDisk());

    $this->imageRepository->store($image);
  }
}
