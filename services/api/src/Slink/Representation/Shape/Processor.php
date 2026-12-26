<?php

declare(strict_types=1);

namespace Slink\Representation\Shape;

use Slink\Feed\Domain\Item as FeedItem;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Representation\Contract\ShapeInterface;
use Slink\Representation\ShapeTag;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final readonly class Processor {
  /**
   * @param iterable<ShapeInterface> $shapes
   */
  public function __construct(
    #[AutowireIterator(ShapeTag::Resource->value)]
    private iterable $shapes,
    private ItemRepositoryInterface $items,
    private NormalizerInterface $normalizer,
  ) {
  }

  /**
   * @param array<string> $resourceIds
   * @return array<string, array<string, mixed>>
   */
  public function resources(array $resourceIds, Options $options): array {
    $resourceIds = array_values(array_unique($resourceIds));

    if ($resourceIds === []) {
      return [];
    }

    $shapes = [];

    foreach ($this->shapes as $shape) {
      $shapes = [...$shapes, ...$shape->shapes($resourceIds, $options)];
    }

    return $shapes;
  }

  /**
   * @param list<FeedItem> $items
   * @return list<array<string, mixed>>
   */
  public function feed(array $items, Options $options): array {
    $resourceIds = [];
    $groupIds = [];

    foreach ($items as $item) {
      if ($item->getResource() !== null) {
        $resourceIds[] = $item->getResourceId();
      }

      if ($item->getGroup() !== null) {
        $groupIds[] = $item->getGroup()->getUuid();
      }
    }

    $shapes = $this->resources($resourceIds, $options);
    $groupCounts = $this->items->countByFeedIds($groupIds, $options->audience());
    $rows = [];

    foreach ($items as $item) {
      $row = $this->envelope($item);

      if ($item->getResource() !== null) {
        if (!isset($shapes[$item->getResourceId()])) {
          continue;
        }

        $row['resource'] = $shapes[$item->getResourceId()];
        $rows[] = $row;
        continue;
      }

      $group = $item->getGroup();

      if ($group === null) {
        continue;
      }

      $row['group'] = [
        'id' => $group->getUuid(),
        'name' => $group->getName(),
        'itemCount' => $groupCounts[$group->getUuid()] ?? 0,
      ];
      $rows[] = $row;
    }

    return $rows;
  }

  /**
   * @return array<string, mixed>
   */
  public function envelope(FeedItem $item): array {
    return [
      'id' => $item->getUuid(),
      'position' => $item->getPosition()->value,
      'addedAt' => $this->normalizer->normalize($item->getAddedAt()),
    ];
  }
}
