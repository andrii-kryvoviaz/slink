<?php

declare(strict_types=1);

namespace Slink\Share\Domain\Service;

use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\ValueObject\TargetPath;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface ShareableMetaProviderInterface {
  public function supports(): ResourceType;

  public function prefix(): string;

  public function targetPath(string $id): TargetPath;

  public function autoPublish(): bool;

  public function guestGate(): string;

  public function grants(): ResourceAccess;

  /**
   * @param list<string> $ids
   * @return array<string, array{id: string, name: string, previewUrl: ?string, width?: int, height?: int, format?: string}>
   */
  public function resolve(array $ids): array;
}
