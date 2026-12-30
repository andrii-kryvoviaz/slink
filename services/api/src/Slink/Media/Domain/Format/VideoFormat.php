<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\Attribute\Marks;

#[Setting('media.allowedVideoFormats')]
enum VideoFormat: string implements Format {
  #[Mime('video/mp4', 'video/x-m4v')]
  #[Alias('m4v')]
  #[Strippable]
  case MP4 = 'mp4';

  #[Mime('video/webm')]
  #[Strippable]
  case WebM = 'webm';

  #[Mime('video/quicktime')]
  #[Strippable]
  case MOV = 'mov';

  #[Mime('video/x-matroska', 'video/matroska')]
  #[Strippable]
  case MKV = 'mkv';

  public static function ofMime(?string $mimeType): ?static {
    return array_find(self::cases(), static fn (self $format): bool => in_array($mimeType, $format->mimeTypes(), true));
  }

  public static function allowedBy(AllowedFormats $setting): array {
    return array_values(array_filter(self::cases(), $setting->allows(...)));
  }

  public function type(): ResourceType {
    return ResourceType::Video;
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
