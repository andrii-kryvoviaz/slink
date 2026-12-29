<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

trait SwitchesKernels {
  protected static ?string $class = null;

  private function useKernel(string $class): void {
    static::$class = $class;
    $this->useEnv([]);
  }
}
