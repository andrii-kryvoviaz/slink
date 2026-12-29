<?php

declare(strict_types=1);

namespace Slink\Representation\Shape;

use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item as FeedItem;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Representation\Contract\ShapeInterface;
use Slink\Representation\ShapeTag;
use Slink\Resource\Domain\Service\VisibilityInterface;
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
    private VisibilityInterface $visibility,
  ) {
  }

  /**
   * @param array<string> $resourceIds
   * @return array<string, array<string, mixed>>
   */
  public function resources(array $resourceIds, Audience $audience, Options $options = new Options()): array {
    $resourceIds = array_values(array_unique($resourceIds));

    return $this->shapes($resourceIds, $this->visibility->among($resourceIds), $audience, $options);
  }

  /**
   * @param array<string> $resourceIds
   * @return array<string, array<string, mixed>>
   */
  public function published(array $resourceIds, Audience $audience, Options $options = new Options()): array {
    $publicIds = $this->visibility->among(array_values(array_unique($resourceIds)));

    return $this->shapes($publicIds, $publicIds, $audience, $options);
  }

  /**
   * @param list<FeedItem> $items
   * @return list<array<string, mixed>>
   */
  public function feed(Feed $root, array $items, Audience $audience): array {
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

    $shapes = $this->resources($resourceIds, $audience, new Options(collectionId: $root->scope()));
    $groupCounts = $this->items->countByFeedIds($groupIds, $audience);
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
   * @return array<string, mixed>|null
   */
  public function item(Feed $root, string $resourceId, Audience $audience): ?array {
    $options = new Options(collectionId: $root->scope(), detailed: true);

    return $this->resources([$resourceId], $audience, $options)[$resourceId] ?? null;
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

  /**
   * @param list<string> $resourceIds
   * @param list<string> $publicIds
   * @return array<string, array<string, mixed>>
   */
  private function shapes(array $resourceIds, array $publicIds, Audience $audience, Options $options): array {
    if ($resourceIds === []) {
      return [];
    }

    $shapes = [];

    foreach ($this->shapes as $shape) {
      $shapes = [...$shapes, ...$shape->shapes($resourceIds, $publicIds, $audience, $options)];
    }

    return $shapes;
  }
}
