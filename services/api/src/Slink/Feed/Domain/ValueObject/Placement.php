<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\ValueObject;

use Slink\Feed\Domain\Enum\Side;
use Slink\Feed\Domain\Item;
use Slink\Shared\Domain\Exception\InvalidArgumentException;

final readonly class Placement {
  private function __construct(
    public ?string $feedId,
    public ?string $anchorId,
    public Side $side,
  ) {
  }

  /**
   * @throws InvalidArgumentException
   */
  public static function of(?string $before, ?string $after, ?string $feedId): self {
    if ($before !== null && $after !== null) {
      throw new InvalidArgumentException('Name only one item to place the moved item before or after.', 'before');
    }

    if ($before === null && $after === null && $feedId === null) {
      throw new InvalidArgumentException('Name an item to place the moved item before or after, or a feed to move it to.', 'before');
    }

    if ($before !== null) {
      return new self($feedId, $before, Side::Before);
    }

    return new self($feedId, $after, Side::After);
  }

  /**
   * @throws InvalidArgumentException
   */
  public function anchorOf(Item $moved): ?string {
    if ($this->anchorId === $moved->getUuid()) {
      throw new InvalidArgumentException('An item cannot be placed next to itself.', 'before');
    }

    return $this->anchorId;
  }
}
