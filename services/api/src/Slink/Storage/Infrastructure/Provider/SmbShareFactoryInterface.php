<?php

declare(strict_types=1);

namespace Slink\Storage\Infrastructure\Provider;

use Icewind\SMB\IShare;
use Slink\Settings\Domain\ValueObject\Storage\SmbStorageSettings;

interface SmbShareFactoryInterface {
  public function create(SmbStorageSettings $settings): IShare;
}
