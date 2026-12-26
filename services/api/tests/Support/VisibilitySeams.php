<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\MockObject\Stub;
use Slink\Shared\Domain\ValueObject\ID;

trait VisibilitySeams {
  /**
   * @return class-string
   */
  protected static function visibility(): string {
    $root = \dirname(__DIR__, 2) . '/src/Slink';
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

    /** @var \SplFileInfo $file */
    foreach ($files as $file) {
      if (!\in_array($file->getFilename(), ['Visibility.php', 'VisibilityInterface.php'], true)) {
        continue;
      }

      $path = \substr($file->getPathname(), \strlen($root) + 1, -4);
      $port = 'Slink\\' . \str_replace('/', '\\', $path);

      if (\interface_exists($port)) {
        return $port;
      }
    }

    self::fail('Slink declares no Visibility port');
  }

  protected function visibilityAnswering(bool $isPublic): Stub {
    $visibility = $this->createStub(self::visibility());
    $visibility->method('isPublic')->willReturn($isPublic);

    return $visibility;
  }

  protected static function publicity(mixed $visibility, string $resourceId): mixed {
    return $visibility->isPublic(ID::fromString($resourceId));
  }

  /**
   * @template T of object
   * @param class-string<T> $class
   * @return T
   */
  protected static function assembled(string $class, object|int ...$dependencies): object {
    $arguments = [];

    foreach (new \ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $parameter) {
      $arguments[$parameter->getName()] = self::dependency($parameter, $dependencies);
    }

    return new $class(...$arguments);
  }

  /**
   * @param array<object|int> $dependencies
   */
  private static function dependency(\ReflectionParameter $parameter, array $dependencies): object|int {
    $type = \ltrim((string) $parameter->getType(), '?');

    foreach ($dependencies as $dependency) {
      if (\get_debug_type($dependency) === $type || $dependency instanceof $type) {
        return $dependency;
      }
    }

    self::fail(\sprintf('%s takes an unexpected %s', $parameter->getDeclaringClass()?->getName(), $type));
  }
}
