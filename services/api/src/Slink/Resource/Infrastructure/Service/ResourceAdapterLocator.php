<?php

declare(strict_types=1);

namespace Slink\Resource\Infrastructure\Service;

use Psr\Container\ContainerInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

final readonly class ResourceAdapterLocator {
  public function __construct(
    #[AutowireLocator(ResourceAdapterInterface::class)]
    private ContainerInterface $locator,
  ) {
  }

  public function get(ResourceType $type): ResourceAdapterInterface {
    if (!$this->locator->has($type->value)) {
      throw new \LogicException(sprintf('No resource adapter is registered for type "%s".', $type->value));
    }

    $adapter = $this->locator->get($type->value);

    if (!$adapter instanceof ResourceAdapterInterface) {
      throw new \LogicException(sprintf('Resource adapter for type "%s" is misconfigured.', $type->value));
    }

    return $adapter;
  }

  public function supports(ResourceType $type, string $capability): bool {
    return is_a($this->get($type)->resourceClass(), $capability, true);
  }

  /**
   * @param list<ResourceView> $resources
   * @return array<string, array{title: string, cover: ?string, link: string}>
   */
  public function resolve(array $resources): array {
    $idsByType = [];
    foreach ($resources as $resource) {
      $idsByType[$resource->getType()->value][$resource->getUuid()] = true;
    }

    $cards = [];
    foreach ($idsByType as $type => $ids) {
      $cards += $this->get(ResourceType::from($type))->resolve(array_keys($ids));
    }

    return $cards;
  }
}
