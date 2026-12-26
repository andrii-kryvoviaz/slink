<?php

declare(strict_types=1);

namespace Slink\Representation\Provider;

use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Representation\Context\ImageContext;
use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\ImageProviderInterface;
use Slink\Representation\ProviderTag;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

#[AutoconfigureTag(ProviderTag::Image->value)]
final readonly class CollectionDataProvider implements ImageProviderInterface {
  public function __construct(
    private ItemRepositoryInterface $items,
    private NormalizerInterface $normalizer,
  ) {
  }

  public function getProviderKey(): string {
    return 'collections';
  }

  public function supports(ContextInterface $context): bool {
    return $context->hasGroup('collection');
  }

  /**
   * @param ImageContext $context
   * @return array<string, array<array{id: string, name: string}>>
   */
  public function fetch(ContextInterface $context): array {
    return array_map( // @phpstan-ignore return.type
      fn(array $collections) => array_map(
        fn(CollectionView $c) => $this->normalizer->normalize($c, context: ['groups' => ['reference']]),
        $collections
      ),
      $this->items->getCollectionsByImageIds($context->imageIds)
    );
  }
}
