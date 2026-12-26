<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Repository;

use Slink\Media\Domain\Media;
use Slink\Shared\Domain\DataStructures\HashMap;
use Slink\Shared\Domain\ValueObject\ID;

interface MediaStoreRepositoryInterface {

  public function get(ID $id): Media;

  /**
   * @param list<string> $ids
   */
  public function getByIds(array $ids): HashMap;

  public function store(Media $media): void;

  public function flush(): void;
}
