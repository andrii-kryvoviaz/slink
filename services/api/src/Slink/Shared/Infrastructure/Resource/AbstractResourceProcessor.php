<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Resource;

use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Resource\ResourceContextInterface;
use Slink\Shared\Application\Resource\ResourceDataProviderInterface;
use Slink\Shared\Application\Resource\ResourceInterface;
use Slink\Shared\Application\Resource\ResourceProcessorInterface;
use Slink\Shared\Domain\ValueObject\ResourceData;

abstract readonly class AbstractResourceProcessor implements ResourceProcessorInterface {
  /**
   * @retrun class-string<ResourceInterface>
   */
  abstract protected function resourceName(): string;

  /**
   * @return iterable<ResourceDataProviderInterface>
   */
  abstract protected function getDataProviders(): iterable;

  private function aggregate(ResourceContextInterface $context): ResourceData {
    $data = new ResourceData();

    foreach ($this->getDataProviders() as $provider) {
      if ($provider->supports($context)) {
        $data = $data->withProvider(
          $provider->getProviderKey(),
          $provider->fetch($context)
        );
      }
    }

    return $data;
  }

  protected function resource(object $entity, ResourceData $data, ResourceContextInterface $context): ResourceInterface {
    $className = $this->resourceName();

    /** @var ResourceInterface */
    return new $className($entity, $data);
  }

  /**
   * @param iterable<object> $entities
   * @param ResourceContextInterface $context
   * @return \Iterator<Item>
   */
  public function many(iterable $entities, ResourceContextInterface $context): iterable {
    $data = $this->aggregate($context);

    foreach ($entities as $entity) {
      yield Item::fromResource($this->resource($entity, $data, $context), $context);
    }
  }

  /**
   * @param object $entity
   * @param ResourceContextInterface $context
   * @return Item
   */
  public function one(object $entity, ResourceContextInterface $context): Item {
    $iterator = $this->many([$entity], $context);
    return $iterator->current();
  }
}