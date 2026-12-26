<?php

declare(strict_types=1);

namespace Slink\Representation\Shape;

use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Domain\Service\CollectionCoverGeneratorInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Representation\Contract\ShapeInterface;
use Slink\Representation\ShapeTag;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Domain\ValueObject\Cursor;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

#[AutoconfigureTag(ShapeTag::Resource->value)]
final readonly class Collection implements ShapeInterface {
  public function __construct(
    private CollectionRepositoryInterface $collections,
    private ItemRepositoryInterface $items,
    private VisibilityInterface $visibility,
    private CollectionCoverGeneratorInterface $covers,
    private NormalizerInterface $normalizer,
  ) {
  }

  public function shapes(array $ids, Options $options): array {
    if ($ids === []) {
      return [];
    }

    $views = $this->collections->findByIds($ids);

    if ($views === []) {
      return [];
    }

    $collectionIds = array_values(array_map(static fn (CollectionView $collection): string => $collection->getUuid(), $views));
    $publicIds = array_flip($this->visibility->among($collectionIds));
    $coverImages = $this->items->getFirstImageIdsByCollectionIds($collectionIds);
    $itemCounts = [];

    if ($options->counted) {
      $itemCounts = $this->items->countByCollectionIds($collectionIds, $options->audience());
    }

    $shapes = [];

    foreach ($views as $collection) {
      $id = $collection->getUuid();
      $resource = $collection->getResource();

      $card = [
        'name' => $collection->getName(),
        'coverUrl' => $this->cover($id, $coverImages[$id] ?? []),
      ];

      if ($options->counted) {
        $card['itemCount'] = $itemCounts[$id] ?? 0;
      }

      $shapes[$id] = [
        'id' => $id,
        'type' => ResourceType::Collection->value,
        'owner' => $this->owner($collection),
        'isPublic' => isset($publicIds[$id]),
        'views' => $resource->getViews(),
        'createdAt' => $this->date($collection->getCreatedAt(), $id),
        'updatedAt' => $this->date($collection->getUpdatedAt(), $id),
        'description' => $collection->getDescription(),
        'collection' => $card,
      ];
    }

    return $shapes;
  }

  /**
   * @param string[] $imageIds
   */
  private function cover(string $id, array $imageIds): ?string {
    $url = $this->covers->getCoverUrl($id, $imageIds);

    if ($url === null) {
      return null;
    }

    return sprintf('%s?v=%s', $url, hash('xxh128', implode(',', $imageIds)));
  }

  /**
   * @return array<string, mixed>
   */
  private function owner(CollectionView $collection): array {
    $normalized = $this->normalizer->normalize($collection->getUser(), context: ['groups' => ['public']]);

    return is_array($normalized) ? $normalized : [];
  }

  /**
   * @return array<string, mixed>|null
   */
  private function date(?DateTime $date, string $id): ?array {
    if ($date === null) {
      return null;
    }

    return [
      'formattedDate' => Cursor::fromEntityData($date, $id)->timestamp,
      'timestamp' => $date->getUnixTimeStamp(),
    ];
  }
}
