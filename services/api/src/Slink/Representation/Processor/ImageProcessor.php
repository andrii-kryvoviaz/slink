<?php

declare(strict_types=1);

namespace Slink\Representation\Processor;

use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Representation\Context\ImageContext;
use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\ProviderInterface;
use Slink\Representation\Contract\RepresentationInterface;
use Slink\Representation\Data;
use Slink\Representation\Image;
use Slink\Representation\ProviderTag;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Security\Viewer;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class ImageProcessor extends AbstractProcessor {
  /**
   * @param iterable<ProviderInterface> $providers
   */
  public function __construct(
    #[AutowireIterator(ProviderTag::Image->value)]
    protected iterable $providers,
  ) {
  }

  /**
   * @return string
   */
  protected function representationName(): string {
    return Image::class;
  }

  /**
   * @return iterable<ProviderInterface>
   */
  protected function getDataProviders(): iterable {
    return $this->providers;
  }

  protected function represent(object $entity, Data $data, ContextInterface $context): RepresentationInterface {
    if (!$entity instanceof ImageView || !$context instanceof ImageContext) {
      return parent::represent($entity, $data, $context);
    }

    return new Image($entity, $data, Viewer::fromIdentifier($context->viewerUserId));
  }

  /**
   * @param iterable<object> $entities
   * @param ContextInterface $context
   * @return iterable<Item>
   */
  public function many(iterable $entities, ContextInterface $context): iterable {
    if (!is_array($entities)) {
      $entities = iterator_to_array($entities, preserve_keys: false);
    }

    if ($context instanceof ImageContext) {
      $imageIds = array_values(array_map(
        static fn(ImageView $view): string => $view->getUuid(),
        array_filter($entities, static fn(object $entity): bool => $entity instanceof ImageView),
      ));

      $context = $context->withImageIds($imageIds);
    }

    return parent::many($entities, $context);
  }
}
