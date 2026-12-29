<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\DeleteMedia;

use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class DeleteMediaHandler implements CommandHandlerInterface {
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(
    DeleteMediaCommand $command,
    string $id,
    ResourceAccess $right = ResourceAccess::Delete,
  ): void {
    $media = $this->mediaStore->get(ID::fromString($id));

    if (!$this->access->isGranted($right, $media->resource())) {
      throw new ForbiddenException();
    }

    $media->delete($command->preserveOnDisk());

    $this->mediaStore->store($media);
  }
}
