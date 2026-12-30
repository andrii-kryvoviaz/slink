<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use Slink\Shared\Domain\Attribute\Marks;

trait FormatBehaviour {
  public static function ofMime(?string $mimeType): ?static {
    return array_find(self::cases(), static fn (self $format): bool => in_array($mimeType, $format->mimeTypes(), true));
  }

  public static function allowedBy(AllowedFormats $setting): array {
    $allowed = [];

    foreach (self::cases() as $format) {
      if ($setting->allows($format)) {
        $allowed[] = $format;
      }
    }

    return $allowed;
  }

  public function label(): string {
    return $this->name;
  }

  public function mimeTypes(): array {
    return Marks::of($this)->get(Mime::class)->types;
  }

  public function is(string $ability): bool {
    return Marks::of($this)->has($ability);
  }
}
