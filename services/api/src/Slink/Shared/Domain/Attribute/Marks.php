<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Attribute;

use LogicException;
use ReflectionClass;
use ReflectionEnumUnitCase;
use UnitEnum;

final readonly class Marks {
  private function __construct(
    private ReflectionClass|ReflectionEnumUnitCase $subject,
  ) {
  }

  public static function of(UnitEnum $case): self {
    return new self(new ReflectionEnumUnitCase($case, $case->name));
  }

  /**
   * @param class-string $class
   */
  public static function on(string $class): self {
    return new self(new ReflectionClass($class));
  }

  /**
   * @param class-string $mark
   */
  public function has(string $mark): bool {
    return $this->subject->getAttributes($mark) !== [];
  }

  /**
   * @template T of object
   * @param class-string<T> $mark
   * @return T
   */
  public function get(string $mark): object {
    foreach ($this->subject->getAttributes($mark) as $attribute) {
      return $attribute->newInstance();
    }

    throw new LogicException(sprintf('%s has no %s.', $this->subject->getName(), $mark));
  }
}
