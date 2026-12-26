<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\Service;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Share\Domain\Enum\ShareableType;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;

final readonly class CollectionShareableMetaProvider implements ShareableMetaProviderInterface {
  public function __construct(
    private ResourceAdapterLocator $adapters,
  ) {}

  public function supports(): ShareableType {
    return ShareableType::Collection;
  }

  public function resolve(array $ids): array {
    if ($ids === []) {
      return [];
    }

    $meta = [];
    foreach ($this->adapters->get(ResourceType::Collection)->resolve($ids) as $id => $card) {
      $meta[$id] = [
        'id' => $id,
        'name' => $card['title'],
        'previewUrl' => $card['cover'],
      ];
    }

    return $meta;
  }
}
