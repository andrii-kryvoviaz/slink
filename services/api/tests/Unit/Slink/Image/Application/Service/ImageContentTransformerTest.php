<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\ImageContentTransformer;
use Slink\Image\Domain\Service\ImageRetrievalInterface;
use Slink\Image\Domain\Service\ImageSanitizerInterface;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Share\Infrastructure\Service\ShareUrlBuilder;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Slink\Shared\Infrastructure\Security\HmacUrlSignature;

final class ImageContentTransformerTest extends TestCase {
  private const string IMAGE = '3f0c1f9e-5b1a-4c57-9d35-0a6f2b7c8d91';
  private const string SECRET = 'variant-table-secret';

  #[Test]
  #[TestWith([ImageFormat::JPEG, 'jpg', true])]
  #[TestWith([ImageFormat::JPEG, 'JPEG', true])]
  #[TestWith([ImageFormat::PNG, 'avif', true])]
  #[TestWith([ImageFormat::PNG, 'svg', false])]
  #[TestWith([ImageFormat::PNG, 'tiff', false])]
  #[TestWith([ImageFormat::PNG, 'mp3', false])]
  #[TestWith([ImageFormat::SVG, 'svg', true])]
  #[TestWith([ImageFormat::SVG, 'png', false])]
  #[TestWith([ImageFormat::TIFF, 'tiff', true])]
  #[TestWith([ImageFormat::TIFF, 'jpg', false])]
  #[TestWith([ImageFormat::SVG, 'original', true])]
  #[TestWith([ImageFormat::SVG, '', true])]
  #[TestWith([ImageFormat::SVG, null, true])]
  public function aFormatIsServedAsItselfAndAsWhatItCanBeWrittenIn(ImageFormat $format, ?string $extension, bool $served): void {
    if (!$served) {
      $this->expectExceptionObject(new InvalidArgumentException('This file is not available in this format.', 'format'));
    }

    self::assertEquals(new Variant($extension), $this->transformer()->variant($format, $extension, []));
  }

  #[Test]
  #[TestWith(['width=300&height=200&crop=1&filter=cool&format=webp', '.webp?width=300&height=200&crop=1&filter=cool&s=f8e5501fe1182ee9bdfcafd6e52c7c5915e37514ec7548a54b3defc84d7ee46d'])]
  #[TestWith(['filter=cool&crop=1&height=200&width=300&format=webp', '.webp?width=300&height=200&crop=1&filter=cool&s=f8e5501fe1182ee9bdfcafd6e52c7c5915e37514ec7548a54b3defc84d7ee46d'])]
  #[TestWith(['format=webp', '.webp'])]
  #[TestWith(['format=jpg', '.jpg'])]
  #[TestWith(['format=JPG', '.JPG'])]
  #[TestWith(['format=original', '.png'])]
  #[TestWith(['format=', '.png'])]
  #[TestWith(['width=300&format=original', '.png?width=300&s=382c2b701295a0b994f06636157e3061377928ee7b5a8ade24f5dfe65a9d8511'])]
  #[TestWith(['width=300&format=webp', '.webp?width=300&s=382c2b701295a0b994f06636157e3061377928ee7b5a8ade24f5dfe65a9d8511'])]
  public function aShareKeepsTheAddressAndTheSignatureOfTheOldRelease(string $query, string $address): void {
    \parse_str($query, $parameters);
    self::assertIsString($parameters['format']);
    $variant = $this->transformer()->variant(ImageFormat::PNG, $parameters['format'], $parameters);
    $target = new ShareUrlBuilder(new HmacUrlSignature(self::SECRET))->buildTargetPath(self::IMAGE, self::IMAGE . '.png', $variant);

    self::assertSame('/media/' . self::IMAGE . $address, $target->toString());
  }

  private function transformer(): ImageContentTransformer {
    return new ImageContentTransformer(
      $this->createStub(ImageRetrievalInterface::class),
      $this->createStub(ImageSanitizerInterface::class),
    );
  }
}
