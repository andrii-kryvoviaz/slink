<?php

declare(strict_types=1);

namespace Slink\Storage\Domain\Service;

use Slink\Storage\Domain\ValueObject\StorageUsage;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface StorageUsageProviderInterface {
  public function getUsage(): StorageUsage;
  
  public static function getAlias(): string;
}