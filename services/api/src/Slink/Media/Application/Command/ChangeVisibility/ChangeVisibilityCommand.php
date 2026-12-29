<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\ChangeVisibility;

use Slink\Media\Application\Batch\BatchCommandInterface;
use Slink\Media\Application\Batch\Selection;

final readonly class ChangeVisibilityCommand implements BatchCommandInterface {
  /**
   * @param list<string> $ids
   */
  public function __construct(
    #[Selection]
    private array $ids,

    private bool $isPublic,
  ) {
  }

  public function ids(): array {
    return $this->ids;
  }

  public function isPublic(): bool {
    return $this->isPublic;
  }
}
