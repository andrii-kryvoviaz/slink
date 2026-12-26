<?php

declare(strict_types=1);

namespace Slink\Representation\Processor;

use Slink\Representation\Contract\ProviderInterface;
use Slink\Representation\Item;
use Slink\Representation\ProviderTag;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class ItemProcessor extends AbstractProcessor {
  /**
   * @param iterable<ProviderInterface> $providers
   */
  public function __construct(
    #[AutowireIterator(ProviderTag::CollectionItem->value)]
    protected iterable $providers,
  ) {
  }

  protected function representationName(): string {
    return Item::class;
  }

  protected function getDataProviders(): iterable {
    return $this->providers;
  }
}
