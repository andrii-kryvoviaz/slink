<?php

declare(strict_types=1);

namespace Slink\Resource\Application\Http\RequestValueResolver;

use Slink\Resource\Application\Guard\Capability;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Enum\Segment;
use Slink\Resource\Domain\HasResource;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

final readonly class ResourceValueResolver implements ValueResolverInterface {
  public function __construct(
    private Capability $capability,
    private ResourceAdapterLocator $adapters,
  ) {
  }

  /**
   * @return iterable<HasResource>
   */
  public function resolve(Request $request, ArgumentMetadata $argument): iterable {
    $capability = $argument->getType();

    if ($capability === null || !interface_exists($capability) || !is_a($capability, HasResource::class, true)) {
      return [];
    }

    $segment = Segment::tryFrom($request->attributes->getString('type'));

    if ($segment === null) {
      throw new NotFoundException();
    }

    $id = $request->attributes->getString('id');
    $resource = $this->capability->ensure($id, $capability, ResourceType::under($segment));

    return [$this->adapters->get($resource->getType())->load(ID::fromString($id))];
  }
}
