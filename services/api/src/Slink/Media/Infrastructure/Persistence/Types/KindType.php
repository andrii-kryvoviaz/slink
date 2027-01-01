<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\Persistence\Types;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonType;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\Kind;
use Slink\Media\Domain\ValueObject\Video;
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
    $stored = (array) parent::convertToPHPValue($value, $platform);
    $facts = \array_diff_key($stored, ['type' => null]);

    $create = match (ResourceType::tryFrom((string) ($stored['type'] ?? ''))) {
      ResourceType::Image => $this->image(...),
      ResourceType::Video => $this->video(...),
      ResourceType::Collection, null => throw new \LogicException(\sprintf('The media kind %s has no known type.', \json_encode($stored))),
    };

    try {
      return $create(...$facts);
    } catch (\Error|\InvalidArgumentException $error) {
      throw new \LogicException(\sprintf('The media kind %s is damaged: %s', \json_encode($stored), $error->getMessage()), previous: $error);
    }
  }

  private function image(int $width, int $height): Image {
    if ($width <= 0 || $height <= 0) {
      return new Image(null);
    }

    return new Image(new Dimensions($width, $height));
  }

  private function video(int $width, int $height, float $duration, string $poster): Video {
    return new Video(new Dimensions($width, $height), $duration, Poster::from($poster));
  }
}
