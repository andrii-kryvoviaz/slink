<?php

declare(strict_types=1);

namespace Tests\Support;

use Slink\Media\Domain\Format\AllowedFormats;
use Slink\Media\Domain\Format\Convertible;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\Mime;
use Slink\Media\Domain\Format\Resizable;
use Slink\Media\Domain\Format\Sanitizable;
use Slink\Media\Domain\Format\Setting;
use Slink\Media\Domain\Format\Strippable;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\Attribute\Marks;

#[Setting('media.allowedVideoFormats')]
enum VideoFormat: string implements Format {
  #[Mime('video/mp4')]
  #[Resizable, Strippable, Convertible, Sanitizable]
  case MP4 = 'mp4';

  public static function ofMime(?string $mimeType): ?static {
    return \array_find(self::cases(), static fn (self $format): bool => \in_array($mimeType, $format->mimeTypes(), true));
  }

  public static function allowedBy(AllowedFormats $setting): array {
    return \array_filter(self::cases(), $setting->allows(...));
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
