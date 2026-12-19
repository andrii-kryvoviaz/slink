<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Image\Domain\Image;
use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Shared\Domain\ValueObject\ID;

final class RivalImageStore implements ImageStoreRepositoryInterface {
  private int $_rivals = 0;

  public function __construct(private readonly ImageStoreRepositoryInterface $_store) {}

  public function rival(int $count): void {
    $this->_rivals = $count;
  }

  public function get(ID $id): Image {
    return $this->_store->get($id);
  }

  public function store(Image $image): void {
    if ($this->_rivals > 0) {
      $this->_rivals--;
      $rival = $this->_store->get(ID::fromString($image->aggregateRootId()->toString()));
      $rival->updateAttributes(clone $rival->getAttributes()->withDescription('rival'));
      $this->_store->store($rival);
    }

    $this->_store->store($image);
  }
}
