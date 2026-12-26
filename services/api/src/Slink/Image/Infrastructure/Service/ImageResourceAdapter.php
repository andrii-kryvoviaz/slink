<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service;

use Slink\Image\Domain\Image;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(ResourceType::Image->value)]
final readonly class ImageResourceAdapter implements ResourceAdapterInterface {
  public function __construct(
    private ImageRepositoryInterface $imageRepository,
  ) {}

  public function resourceClass(): string {
    return Image::class;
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
