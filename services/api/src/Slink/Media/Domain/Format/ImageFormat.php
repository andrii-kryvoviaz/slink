<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\Attribute\Marks;

#[Setting('media.allowedFormats')]
enum ImageFormat: string implements Format {
  #[Reference(1)]
  #[Mime('image/png')]
  #[Resizable, Strippable, Animatable]
  case PNG = 'png';

  #[Reference(2)]
  #[Mime('image/jpeg', 'image/jpg')]
  #[Alias('jpg')]
  #[Resizable, Strippable]
  case JPEG = 'jpeg';

  #[Reference(3)]
  #[Mime('image/gif')]
  #[Resizable, Animatable]
  case GIF = 'gif';

  #[Reference(4)]
  #[Mime('image/webp')]
  #[Resizable, Strippable, Animatable]
  case WebP = 'webp';

  #[Reference(5)]
  #[Mime('image/avif')]
  #[Resizable, Strippable, Animatable]
  case AVIF = 'avif';

  #[Reference(6)]
  #[Mime('image/svg+xml', 'image/svg')]
  #[Sanitizable, Scalable]
  case SVG = 'svg';

  #[Reference(7)]
  #[Mime('image/bmp')]
  #[Resizable]
  case BMP = 'bmp';

  #[Reference(8)]
  #[Mime('image/vnd.microsoft.icon', 'image/x-icon')]
  case ICO = 'ico';

  #[Reference(9)]
  #[Mime('image/x-tga', 'image/targa', 'image/tga', 'image/x-targa', 'application/tga')]
  #[Convertible]
  case TGA = 'tga';

  #[Reference(10)]
  #[Mime('image/heic', 'image/heif')]
  #[Convertible]
  case HEIC = 'heic';

  #[Reference(11)]
  #[Mime('image/tiff', 'image/tif')]
  #[Convertible]
  case TIFF = 'tiff';

  public static function ofMime(?string $mimeType): ?static {
    return array_find(self::cases(), static fn (self $format): bool => in_array($mimeType, $format->mimeTypes(), true));
  }

  public static function resizable(string $extension): ?self {
    $format = Alias::find(self::class, $extension);

    if ($format === null || !$format->is(Resizable::class)) {
      return null;
    }

    return $format;
  }

  public static function target(string $extension): self {
    return self::resizable($extension) ?? self::JPEG;
  }

  public static function allowedBy(AllowedFormats $setting): array {
    return array_values(array_filter(self::cases(), $setting->allows(...)));
  }

  public function type(): ResourceType {
    return ResourceType::Image;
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
