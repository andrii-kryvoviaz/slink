<?php

declare(strict_types=1);

namespace Slink\Representation\Processor;

use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;
use Slink\Representation\Bookmark;
use Slink\Representation\Context\BookmarkContext;
use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\ProviderInterface;
use Slink\Representation\ProviderTag;
use Slink\Shared\Application\Http\Item;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class BookmarkProcessor extends AbstractProcessor {
  /**
   * @param iterable<ProviderInterface> $providers
   */
  public function __construct(
    #[AutowireIterator(ProviderTag::Bookmark->value)]
    protected iterable $providers,
  ) {
  }

  protected function representationName(): string {
    return Bookmark::class;
  }

  protected function getDataProviders(): iterable {
    return $this->providers;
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

    if ($context instanceof BookmarkContext) {
      $context = $context->withBookmarks(
        array_filter($entities, static fn(object $entity): bool => $entity instanceof BookmarkView),
      );
    }

    return parent::many($entities, $context);
  }
}
