<?php

declare(strict_types=1);

namespace Slink\Representation\Processor;

use Slink\Representation\Contract\ContextInterface;
use Slink\Representation\Contract\ProcessorInterface;
use Slink\Representation\Contract\ProviderInterface;
use Slink\Representation\Contract\RepresentationInterface;
use Slink\Representation\Data;
use Slink\Shared\Application\Http\Item;

abstract readonly class AbstractProcessor implements ProcessorInterface {
  /**
   * @retrun class-string<RepresentationInterface>
   */
  abstract protected function representationName(): string;

  /**
   * @return iterable<ProviderInterface>
   */
  abstract protected function getDataProviders(): iterable;

  private function aggregate(ContextInterface $context): Data {
    $data = new Data();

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

  protected function represent(object $entity, Data $data, ContextInterface $context): RepresentationInterface {
    $className = $this->representationName();

    /** @var RepresentationInterface */
    return new $className($entity, $data);
  }

  /**
   * @param iterable<object> $entities
   * @param ContextInterface $context
   * @return \Iterator<Item>
   */
  public function many(iterable $entities, ContextInterface $context): iterable {
    $data = $this->aggregate($context);

    foreach ($entities as $entity) {
      yield Item::fromRepresentation($this->represent($entity, $data, $context), $context);
    }
  }

  /**
   * @param object $entity
   * @param ContextInterface $context
   * @return Item
   */
  public function one(object $entity, ContextInterface $context): Item {
    $iterator = $this->many([$entity], $context);
    return $iterator->current();
  }
}