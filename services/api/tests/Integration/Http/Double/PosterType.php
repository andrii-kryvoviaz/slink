<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonType;
use Slink\Media\Domain\ValueObject\Kind;
use Slink\Media\Infrastructure\Persistence\Types\KindType;

final class PosterType extends JsonType {
  #[\Override]
  public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): string {
    return new KindType()->convertToDatabaseValue($value, $platform);
  }

  #[\Override]
  public function convertToPHPValue(mixed $value, AbstractPlatform $platform): Kind {
    return new Poster(new KindType()->convertToPHPValue($value, $platform));
  }
}
