<?php

declare(strict_types=1);

namespace Slink\Image\Application\Command\UpdateImage;

use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class AdminUpdateImageHandler implements CommandHandlerInterface {
  public function __construct(
    private ImageStoreRepositoryInterface $imageRepository,
  ) {
  }
  
  public function __invoke(
    AdminUpdateImageCommand $command,
    string $id
  ): void {
    $image = $this->imageRepository->get(ID::fromString($id));
    
    $attributes = clone $image->getAttributes()
      ->withDescription($command->getDescription())
      ->withAlt($command->getAlt());
    
    $image->updateAttributes($attributes);
    
    $this->imageRepository->store($image);
  }
}
