<?php

declare(strict_types=1);

namespace Slink\Share\Application\Service;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class ShareAdapterLocator {
  /**
   * @param iterable<ShareableMetaProviderInterface> $adapters
   */
  public function __construct(
    #[AutowireIterator(ShareableMetaProviderInterface::class)]
    private iterable $adapters,
  ) {}

  public function find(ResourceType $type): ?ShareableMetaProviderInterface {
    foreach ($this->adapters as $adapter) {
      if ($adapter->supports() === $type) {
        return $adapter;
      }
    }

    return null;
  }

  public function get(ResourceType $type): ShareableMetaProviderInterface {
    $adapter = $this->find($type);

    if ($adapter === null) {
      throw new \LogicException(sprintf('No share adapter is registered for type "%s".', $type->value));
    }

    return $adapter;
  }
}
