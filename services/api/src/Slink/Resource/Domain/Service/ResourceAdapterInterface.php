<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\Service;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface ResourceAdapterInterface {
  /**
   * @return class-string
   */
  public function resourceClass(): string;

  /**
   * @param list<string> $ids
   * @return array<string, array{title: string, cover: ?string, link: string}>
   */
  public function resolve(array $ids): array;
}
