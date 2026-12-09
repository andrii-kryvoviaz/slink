<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Http\RequestValueResolver;

use Slink\Shared\Domain\Contract\TopicInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

abstract readonly class AbstractTopicValueResolver implements ValueResolverInterface {
  /**
   * @return iterable<TopicInterface>
   */
  public function resolve(Request $request, ArgumentMetadata $argument): iterable {
    if ($argument->getType() !== TopicInterface::class) {
      return [];
    }

    $topic = $this->parse($request->query->getString($argument->getName()));

    if ($topic === null) {
      return [];
    }

    return [$topic];
  }

  abstract protected function parse(string $value): ?TopicInterface;
}
