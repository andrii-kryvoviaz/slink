<?php

declare(strict_types=1);

namespace Slink\Representation\Context;

use Slink\Feed\Domain\Item;
use Slink\Resource\Domain\Enum\ResourceType;

final readonly class ItemContext extends AbstractContext {
  /**
   * @param array<string> $groups
   * @param array<string> $itemIds
   * @param array<string, array<string>> $itemIdsByType
   */
  public function __construct(
    array $groups = ['public'],
    public array $itemIds = [],
    public array $itemIdsByType = [],
    public ?string $viewerUserId = null,
    public ?string $scopedCollectionId = null,
  ) {
    parent::__construct($groups);
  }

  /**
   * @param iterable<Item> $items
   */
  public function withItems(iterable $items): self {
    $itemIds = [];
    $itemIdsByType = [];

    foreach ($items as $item) {
      $itemId = $item->getResourceId();
      $type = $item->getResourceType()->value;

      $itemIds[] = $itemId;
      $itemIdsByType[$type] ??= [];
      $itemIdsByType[$type][] = $itemId;
    }

    return new self(
      $this->getGroups(),
      $itemIds,
      $itemIdsByType,
      $this->viewerUserId,
      $this->scopedCollectionId,
    );
  }

  public function withScopedCollection(string $collectionId): self {
    return new self(
      $this->getGroups(),
      $this->itemIds,
      $this->itemIdsByType,
      $this->viewerUserId,
      $collectionId,
    );
  }

  public function getScopedCollectionId(): ?string {
    return $this->scopedCollectionId;
  }

  /**
   * @return array<string>
   */
  public function getItemIdsByType(ResourceType $type): array {
    return $this->itemIdsByType[$type->value] ?? [];
  }

  public function hasItemsOfType(ResourceType $type): bool {
    return !empty($this->itemIdsByType[$type->value]);
  }
}
