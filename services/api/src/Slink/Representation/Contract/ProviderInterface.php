<?php

declare(strict_types=1);

namespace Slink\Representation\Contract;

interface ProviderInterface {
  public function getProviderKey(): string;

  public function supports(ContextInterface $context): bool;

  /**
   * @return array<string, mixed>
   */
  public function fetch(ContextInterface $context): array;
}
