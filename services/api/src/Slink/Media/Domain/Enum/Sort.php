<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Enum;

use DateTimeImmutable;
use DateTimeInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\ValueObject\Cursor;
use Slink\Shared\Domain\ValueObject\SortCursor;

enum Sort: string {
  case Created = 'createdAt';
  case Updated = 'updatedAt';
  case Views = 'views';
  case Name = 'fileName';

  /**
   * @return list<string>
   */
  public static function values(): array {
    return array_column(self::cases(), 'value');
  }

  public function cursor(MediaView $media): SortCursor {
    return SortCursor::of($this->key($media), $media->getUuid());
  }

  public function bound(string|int $key): DateTimeImmutable|string|int|null {
    return match ($this) {
      self::Created, self::Updated => Cursor::dateOf((string) $key),
      self::Views, self::Name => $key,
    };
  }

  private function key(MediaView $media): string|int|null {
    return match ($this) {
      self::Created => $this->timestamp($media->getResource()->getCreatedAt(), $media),
      self::Updated => $this->timestamp($media->getAttributes()->getUpdatedAt(), $media),
      self::Views => $media->getResource()->getViews(),
      self::Name => $media->getFileName(),
    };
  }

  private function timestamp(?DateTimeInterface $date, MediaView $media): ?string {
    if ($date === null) {
      return null;
    }

    return Cursor::fromEntityData($date, $media->getUuid())->timestamp;
  }
}
