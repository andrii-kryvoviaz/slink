<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\Enum;

enum ResourceType: string {
  case Image = 'image';
  case Video = 'video';
  case Collection = 'collection';

  public const array MEDIA = [self::Image, self::Video];

  public function isMedia(): bool {
    return in_array($this, self::MEDIA, true);
  }

  /**
   * @return list<string>
   */
  public static function values(): array {
    return array_column(self::cases(), 'value');
  }
}
