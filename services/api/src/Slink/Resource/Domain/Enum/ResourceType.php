<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\Enum;

use Slink\Shared\Domain\Attribute\Marks;

enum ResourceType: string {
  #[Address(Segment::Media)]
  case Image = 'image';

  #[Address(Segment::Media)]
  case Video = 'video';

  #[Address(Segment::Collections)]
  case Collection = 'collection';

  /**
   * @return list<self>
   */
  public static function under(Segment $segment): array {
    return array_values(array_filter(self::cases(), static fn (self $type): bool => $type->segment() === $segment));
  }

  public function segment(): Segment {
    return Marks::of($this)->get(Address::class)->segment;
  }

  public function isMedia(): bool {
    return $this->segment() === Segment::Media;
  }

  /**
   * @return list<string>
   */
  public static function values(): array {
    return array_column(self::cases(), 'value');
  }
}
