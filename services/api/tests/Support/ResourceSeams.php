<?php

declare(strict_types=1);

namespace Tests\Support;

trait ResourceSeams {
  /**
   * @return class-string
   */
  private static function declared(string $name): string {
    if (!\class_exists($name) && !\interface_exists($name)) {
      self::fail(\sprintf('%s is not declared', $name));
    }

    return $name;
  }

  /**
   * @return class-string
   */
  private static function domain(string $name): string {
    return self::declared('Slink\\Resource\\Domain\\' . $name);
  }

  /**
   * @return class-string
   */
  private static function located(string $name): string {
    $root = \dirname(__DIR__, 2) . '/src/Slink/Resource';
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

    /** @var \SplFileInfo $file */
    foreach ($files as $file) {
      if ($file->getFilename() !== $name . '.php') {
        continue;
      }

      $path = \substr($file->getPathname(), \strlen($root) + 1, -4);

      return self::declared('Slink\\Resource\\' . \str_replace('/', '\\', $path));
    }

    self::fail(\sprintf('Slink\\Resource declares no %s', $name));
  }

  private static function resourceOf(mixed $holder): mixed {
    return $holder->resource();
  }

  private static function supports(mixed $locator, mixed $type, string $capability): mixed {
    return $locator->supports($type, $capability);
  }
}
