<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\DependencyInjection\ContainerInterface;

trait ResolvesContracts {
  /**
   * @return class-string
   */
  private function contract(string $name): string {
    self::assertTrue(\class_exists($name) || \interface_exists($name), $name . ' does not exist');

    return $name;
  }

  private function service(ContainerInterface $container, string $name): mixed {
    return $container->get($this->contract($name));
  }
}
