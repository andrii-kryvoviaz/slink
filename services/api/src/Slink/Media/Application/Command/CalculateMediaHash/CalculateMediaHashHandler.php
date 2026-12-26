<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\CalculateMediaHash;

use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\FileSystem\Checksum;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;

final readonly class CalculateMediaHashHandler implements CommandHandlerInterface {
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
    private MediaRepositoryInterface      $mediaRepository,
    private StorageInterface              $storage
  ) {
  }

  public function __invoke(CalculateMediaHashCommand $command): void {
    $mediaView = $this->mediaRepository->oneById($command->getMediaId()->toString());

    $key = $mediaView->key();
    $content = $this->storage->images()->read($key);

    if ($content === null) {
      throw new \RuntimeException(sprintf('Could not read media content for %s', $key->toString()));
    }

    $media = $this->mediaStore->get($command->getMediaId());

    $media->updateMetadata($media->getMetadata()->withHash(Checksum::ofContent($content)->toString()));
    $this->mediaStore->store($media);
  }
}
