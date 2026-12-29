<?php

declare(strict_types=1);

namespace Slink\Share\Application\Service;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\Service\ShareableMetaProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Contracts\Service\ServiceProviderInterface;

final readonly class ShareAdapterLocator {
  /**
   * @param ServiceProviderInterface<ShareableMetaProviderInterface> $adapters
   */
  public function __construct(
    #[AutowireLocator(ShareableMetaProviderInterface::class)]
    private ServiceProviderInterface $adapters,
  ) {}

  public function find(ResourceType $type): ?ShareableMetaProviderInterface {
    if (!$this->adapters->has($type->value)) {
      return null;
    }

    return $this->adapters->get($type->value);
  }

  public function get(ResourceType $type): ShareableMetaProviderInterface {
    $adapter = $this->find($type);

    if ($adapter === null) {
      throw new \LogicException(sprintf('No share adapter is registered for type "%s".', $type->value));
    }

    return $adapter;
  }
}
