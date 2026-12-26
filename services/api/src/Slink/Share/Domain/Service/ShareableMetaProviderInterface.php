<?php

declare(strict_types=1);

namespace Slink\Share\Domain\Service;

use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Share\Domain\ValueObject\TargetPath;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface ShareableMetaProviderInterface {
  public function prefix(): string;

  public function targetPath(string $id): TargetPath;

  public function autoPublish(): bool;

  public function guestGate(): string;

  public function grants(): ResourceAccess;
}
