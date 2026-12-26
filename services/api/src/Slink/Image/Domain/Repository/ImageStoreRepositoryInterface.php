<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Repository;

use Slink\Media\Domain\Media;
use Slink\Shared\Domain\ValueObject\ID;

interface ImageStoreRepositoryInterface {

  public function get(ID $id): Media;

  public function store(Media $image): void;
}
