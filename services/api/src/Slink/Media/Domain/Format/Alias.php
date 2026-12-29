<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use Attribute;
use Slink\Shared\Domain\Attribute\Marks;

#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
final readonly class Alias {
  public function __construct(
    public string $name,
  ) {
  }

  /**
   * @template T of Format
   * @param class-string<T> $family
   * @return T|null
   */
  public static function find(string $family, string $name): ?Format {
    $name = strtolower($name);

    return array_find($family::cases(), static fn (Format $format): bool => in_array($name, self::names($format), true));
  }

  /**
   * @return non-empty-list<string>
   */
  public static function names(Format $format): array {
    $marks = Marks::of($format);

    if (!$marks->has(self::class)) {
      return [(string) $format->value];
    }

    return [$marks->get(self::class)->name, (string) $format->value];
  }
}
