<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\BatchDeleteMedia;

use Slink\Media\Application\Batch\BatchCommandInterface;
use Slink\Media\Application\Batch\Selection;

final readonly class BatchDeleteMediaCommand implements BatchCommandInterface {
  /**
   * @param list<string> $ids
   */
  public function __construct(
    #[Selection]
    private array $ids,

    private bool $preserveOnDisk = false,
  ) {
  }

  public function ids(): array {
    return $this->ids;
  }

  public function preserveOnDisk(): bool {
    return $this->preserveOnDisk;
  }
}
