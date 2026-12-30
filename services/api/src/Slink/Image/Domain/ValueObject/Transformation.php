<?php

declare(strict_types=1);

namespace Slink\Image\Domain\ValueObject;

use Slink\Media\Domain\Enum\ImageFilter;
use Slink\Shared\Domain\Exception\InvalidArgumentException;

final readonly class Transformation {
  public function __construct(
    public ?int $width = null,
    public ?int $height = null,
    public bool $crop = false,
    public ?ImageFilter $filter = null,
  ) {
    if ($width !== null && $width < 0) {
      throw new InvalidArgumentException('Width cannot be negative.', 'width');
    }

    if ($height !== null && $height < 0) {
      throw new InvalidArgumentException('Height cannot be negative.', 'height');
    }
  }

  /**
   * @param array<int|string, mixed> $query
   *
   * @throws InvalidArgumentException
   */
  public static function fromQuery(array $query): self {
    return new self(
      self::size($query, 'width'),
      self::size($query, 'height'),
      self::crop($query),
      self::filter($query),
    );
  }

  /**
   * @throws InvalidArgumentException
   */
  public function visible(): self {
    if ($this->width === 0) {
      throw new InvalidArgumentException('Width should be positive.', 'width');
    }

    if ($this->height === 0) {
      throw new InvalidArgumentException('Height should be positive.', 'height');
    }

    return $this;
  }

  /**
   * @return array<string, int|bool|string>
   */
  public function parameters(): array {
    return array_filter(
      [
        'width' => $this->width,
        'height' => $this->height,
        'crop' => $this->crop,
        'filter' => $this->filter?->value,
      ],
      static fn (int|bool|string|null $value): bool => $value !== null && $value !== false,
    );
  }

  /**
   * @param array<int|string, mixed> $query
   */
  private static function size(array $query, string $name): ?int {
    $value = $query[$name] ?? '';

    if ($value === '') {
      return null;
    }

    if (!is_string($value) || preg_match('/^-?\d+$/D', $value) !== 1) {
      throw new InvalidArgumentException('This value should be a whole number.', $name);
    }

    return (int) $value;
  }

  /**
   * @param array<int|string, mixed> $query
   */
  private static function crop(array $query): bool {
    return filter_var($query['crop'] ?? '', FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)
      ?? throw new InvalidArgumentException('This value should be true or false.', 'crop');
  }

  /**
   * @param array<int|string, mixed> $query
   */
  private static function filter(array $query): ?ImageFilter {
    $value = $query['filter'] ?? null;

    if ($value === null) {
      return null;
    }

    return array_find(ImageFilter::cases(), static fn (ImageFilter $filter): bool => $filter->value === $value)
      ?? throw new InvalidArgumentException('Invalid filter.', 'filter');
  }
}
