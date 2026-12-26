<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\Service;

use Slink\Collection\Domain\Collection;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Domain\Service\CollectionCoverGeneratorInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(ResourceType::Collection->value)]
final readonly class CollectionResourceAdapter implements ResourceAdapterInterface {
  public function __construct(
    private CollectionRepositoryInterface $collectionRepository,
    private CollectionCoverGeneratorInterface $coverGenerator,
  ) {}

  public function resourceClass(): string {
    return Collection::class;
  }

  public function resolve(array $ids): array {
    if ($ids === []) {
      return [];
    }

    $coverUrls = $this->coverGenerator->getCoverUrlsByIds($ids);

    $cards = [];
    foreach ($this->collectionRepository->findByIds($ids) as $collection) {
      $id = $collection->getId();
      $cards[$id] = [
        'title' => $collection->getName(),
        'cover' => $coverUrls[$id] ?? null,
        'link' => '/collection/' . $id,
      ];
    }

    return $cards;
  }
}
