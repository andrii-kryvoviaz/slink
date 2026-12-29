<?php

declare(strict_types=1);

namespace Slink\Resource\Application\Guard;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Shared\Domain\Exception\NotFoundException;

final readonly class Capability {
  public function __construct(
    private ResourceRepositoryInterface $resources,
    private ResourceAdapterLocator $adapters,
  ) {
  }

  /**
   * @param list<ResourceType>|null $types
   */
  public function ensure(string $resourceId, string $capability, ?array $types = null): ResourceView {
    $resource = $this->resources->findById($resourceId);

    if ($resource === null || ($types !== null && !in_array($resource->getType(), $types, true))) {
      throw new NotFoundException();
    }

    if (!$this->adapters->supports($resource->getType(), $capability)) {
      throw new NotFoundException();
    }

    return $resource;
  }
}
