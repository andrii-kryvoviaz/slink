<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain\Format;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Format\Ability;
use Slink\Media\Domain\Format\Animatable;
use Slink\Media\Domain\Format\Convertible;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\Reference;
use Slink\Media\Domain\Format\Resizable;
use Slink\Media\Domain\Format\Sanitizable;
use Slink\Media\Domain\Format\Strippable;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\Attribute\Marks;

final class ImageFormatTest extends TestCase {
  /** @var list<class-string<Ability>> */
  private const array ABILITIES = [
    Resizable::class,
    Strippable::class,
    Convertible::class,
    Sanitizable::class,
    Animatable::class,
  ];

  private const array TABLE = [
    'png' => ['PNG', ['image/png'], [Resizable::class, Strippable::class, Animatable::class], 1],
    'jpeg' => ['JPEG', ['image/jpeg', 'image/jpg'], [Resizable::class, Strippable::class], 2],
    'gif' => ['GIF', ['image/gif'], [Resizable::class, Animatable::class], 4],
    'webp' => ['WebP', ['image/webp'], [Resizable::class, Strippable::class, Animatable::class], 8],
    'avif' => ['AVIF', ['image/avif'], [Resizable::class, Strippable::class, Animatable::class], 16],
    'svg' => ['SVG', ['image/svg+xml', 'image/svg'], [Sanitizable::class], 32],
    'bmp' => ['BMP', ['image/bmp'], [Resizable::class], 64],
    'ico' => ['ICO', ['image/x-icon', 'image/vnd.microsoft.icon'], [], 128],
    'tga' => [
      'TGA',
      ['image/x-tga', 'image/targa', 'image/tga', 'image/x-targa', 'application/tga'],
      [Convertible::class],
      256,
    ],
    'heic' => ['HEIC', ['image/heic', 'image/heif'], [Convertible::class], 512],
    'tiff' => ['TIFF', ['image/tiff', 'image/tif'], [Convertible::class], 1024],
  ];

  #[Test]
  public function everyFormatNamesItsLabelMimeTypesAbilitiesAndNumber(): void {
    $table = [];

    foreach (ImageFormat::cases() as $format) {
      $table[$format->value] = [
        $format->label(),
        $format->mimeTypes(),
        \array_values(\array_filter(self::ABILITIES, $format->is(...))),
        $this->number($format),
      ];
    }

    self::assertSame(self::TABLE, $table);
  }

  #[Test]
  public function everyMimeTypeLeadsBackToItsFormat(): void {
    foreach (ImageFormat::cases() as $format) {
      foreach ($format->mimeTypes() as $mimeType) {
        self::assertSame($format, ImageFormat::ofMime($mimeType), $mimeType);
      }

      self::assertSame(ResourceType::Image, $format->type());
    }
  }

  #[Test]
  #[TestWith([null])]
  #[TestWith(['image/x-bmp'])]
  #[TestWith(['video/mp4'])]
  #[TestWith(['text/plain'])]
  public function anUnknownMimeTypeHasNoFormat(?string $mimeType): void {
    self::assertNull(ImageFormat::ofMime($mimeType));
  }

  #[Test]
  #[TestWith(['jpg', 'jpeg'])]
  #[TestWith(['JPEG', 'jpeg'])]
  #[TestWith(['heif', 'jpeg'])]
  #[TestWith(['TIF', 'jpeg'])]
  #[TestWith(['webp', 'webp'])]
  #[TestWith(['svg', 'jpeg'])]
  #[TestWith(['heic', 'jpeg'])]
  #[TestWith(['original', 'jpeg'])]
  #[TestWith(['', 'jpeg'])]
  public function anExtensionLeadsToTheFormatToWrite(string $requested, string $written): void {
    self::assertSame($written, ImageFormat::target($requested)->value);
  }

  private function number(ImageFormat $format): int {
    $reference = Marks::of($format)->get(Reference::class);
    $numbers = \array_filter(
      \array_map(static fn (int $id): int => 1 << $id, \range(0, 31)),
      $reference->isIn(...),
    );

    return \array_sum($numbers);
  }
}
