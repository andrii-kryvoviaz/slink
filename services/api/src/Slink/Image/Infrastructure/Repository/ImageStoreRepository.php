<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Repository;

use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class ImageStoreRepository implements ImageStoreRepositoryInterface {
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function get(ID $id): Media {
    return $this->mediaStore->get($id);
  }

  public function store(Media $image): void {
    $this->mediaStore->store($image);
  }
}
