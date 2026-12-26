<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service;

use Slink\Image\Domain\Image;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\HasResource;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(ResourceType::Image->value)]
final readonly class ImageResourceAdapter implements ResourceAdapterInterface {
  public function __construct(
    private ImageRepositoryInterface $imageRepository,
    private ImageStoreRepositoryInterface $imageStore,
  ) {}

  public function resourceClass(): string {
    return Image::class;
  }

  public function load(ID $id): HasResource {
    return $this->imageStore->get($id);
  }

  public function resolve(array $ids): array {
    if ($ids === []) {
      return [];
    }

    $cards = [];
    foreach ($this->imageRepository->findByIds($ids) as $image) {
      $cards[$image->getUuid()] = $this->card($image);
    }

    return $cards;
  }

  /**
   * @return array{title: string, cover: string, link: string}
   */
  public function card(ImageView $image): array {
    $fileName = $image->getFileName();

    return [
      'title' => $fileName,
      'cover' => '/image/' . $fileName,
      'link' => '/info/' . $image->getUuid(),
    ];
  }
}
