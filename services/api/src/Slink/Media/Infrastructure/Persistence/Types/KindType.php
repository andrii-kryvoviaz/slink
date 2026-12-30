<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\Persistence\Types;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonType;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\Kind;
use Slink\Resource\Domain\Enum\ResourceType;

final class KindType extends JsonType {
  #[\Override]
  public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): string {
    if (!$value instanceof Kind) {
      throw new \InvalidArgumentException(\sprintf('Could not convert PHP value of type %s to type kind. Expected %s', \get_debug_type($value), Kind::class));
    }

    return \json_encode(['type' => $value->type()->value, ...$value->facts()], JSON_THROW_ON_ERROR);
  }

  #[\Override]
  public function convertToPHPValue(mixed $value, AbstractPlatform $platform): Kind {
    $facts = (array) parent::convertToPHPValue($value, $platform);

    return match ($facts['type'] ?? null) {
      ResourceType::Image->value => $this->image($this->number($facts, 'width'), $this->number($facts, 'height')),
      default => throw new \LogicException(\sprintf('The media kind %s has no known type.', \json_encode($facts))),
    };
  }

  private function image(int $width, int $height): Image {
    if ($width <= 0 || $height <= 0) {
      return new Image(null);
    }

    return new Image(new Dimensions($width, $height));
  }

  /**
   * @param array<mixed> $facts
   */
  private function number(array $facts, string $name): int {
    $number = $facts[$name] ?? null;

    if (!\is_int($number)) {
      throw new \LogicException(\sprintf('The media kind %s has no valid %s.', \json_encode($facts), $name));
    }

    return $number;
  }
}
