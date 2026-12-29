<?php

declare(strict_types=1);

namespace Slink\Media\Application\Batch;

use Slink\Shared\Application\Command\CommandInterface;

interface BatchCommandInterface extends CommandInterface {
  /**
   * @return list<string>
   */
  public function ids(): array;
}
