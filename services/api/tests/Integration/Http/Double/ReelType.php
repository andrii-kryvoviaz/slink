<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonType;
use Slink\Media\Domain\ValueObject\Kind;
use Slink\Media\Infrastructure\Persistence\Types\KindType;

final class ReelType extends JsonType {
  #[\Override]
  public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): string {
    return new KindType()->convertToDatabaseValue($value, $platform);
  }

  #[\Override]
  public function convertToPHPValue(mixed $value, AbstractPlatform $platform): Kind {
    $facts = parent::convertToPHPValue($value, $platform);

    if (\is_array($facts) && ($facts['type'] ?? null) === 'video') {
      return new Reel($facts['duration']);
    }

    return new KindType()->convertToPHPValue($value, $platform);
  }
}
