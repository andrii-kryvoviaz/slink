<?php

declare(strict_types=1);

namespace Tests\Support;

use Slink\Resource\Domain\Resource;
use Slink\Share\Domain\ValueObject\ShareParams;
use Slink\Shared\Domain\ValueObject\ID;

trait ShareSeams {
  private static function params(string $factory, Resource $resource, mixed ...$rest): ShareParams {
    $method = new \ReflectionMethod(ShareParams::class, $factory);
    $type = (string) $method->getParameters()[0]->getType();

    $reference = match ($type) {
      Resource::class => $resource,
      ID::class => $resource->id(),
      'string' => $resource->id()->toString(),
      default => self::fail(\sprintf('ShareParams::%s takes a %s, not a resource or its id', $factory, $type)),
    };

    $params = $method->invoke(null, $reference, ...$rest);
    self::assertInstanceOf(ShareParams::class, $params);

    return $params;
  }
}
