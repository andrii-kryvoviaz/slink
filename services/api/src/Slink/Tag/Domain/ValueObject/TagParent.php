<?php

declare(strict_types=1);

namespace Slink\Tag\Domain\ValueObject;

use Slink\Shared\Domain\ValueObject\ID;

final readonly class TagParent {
  /**
   * @param list<ID> $ancestors
   */
  public function __construct(
    public ID $id,
    public ID $userId,
    public TagPath $path,
    public array $ancestors = [],
  ) {}

  public function descends(ID $id): bool {
    return array_any($this->ancestors, fn(ID $ancestor) => $ancestor->equals($id));
  }
}
