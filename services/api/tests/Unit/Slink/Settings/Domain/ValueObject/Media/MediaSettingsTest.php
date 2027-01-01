<?php

declare(strict_types=1);

namespace Unit\Slink\Settings\Domain\ValueObject\Media;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\Exception\InvalidAllowedFormatsException;
use Slink\Settings\Domain\Exception\InvalidChunkSizeException;
use Slink\Settings\Domain\Exception\InvalidMaxSizeException;
use Slink\Settings\Domain\ValueObject\Media\MediaSettings;

#[Group('sc-1227')]
final class MediaSettingsTest extends TestCase {
  #[Test]
  public function itDefaultsChunkSizeToHumanSizeString(): void {
    $settings = self::media([
      'maxSize' => '5M',
    ]);

    $this->assertSame('2M', $settings->getChunkSize());
  }

  #[Test]
  public function itEmitsChunkSizeAsStringInPayload(): void {
    $settings = self::media([
      'maxSize' => '5M',
      'chunkSize' => '4M',
    ]);

    $this->assertSame('4M', $settings->toPayload()['chunkSize']);
  }

  #[Test]
  public function itKeepsHumanSizeStringChunkSizeAsIs(): void {
    $settings = self::media([
      'maxSize' => '1000M',
      'chunkSize' => '2M',
    ]);

    $this->assertSame('2M', $settings->getChunkSize());
  }

  #[Test]
  #[TestWith(['1536k'])]
  #[TestWith(['1024000k'])]
  public function itLimitsTheMaxSizeByWhatItMeansAndNotByItsNumber(string $maxSize): void {
    $this->assertSame($maxSize, self::media(['maxSize' => $maxSize])->getMaxSize());
  }

  #[Test]
  #[TestWith(['0M'])]
  #[TestWith(['10241M'])]
  #[TestWith(['10485761k'])]
  public function itRejectsAMaxSizeOutsideTheLimits(string $maxSize): void {
    $this->expectException(InvalidMaxSizeException::class);

    self::media(['maxSize' => $maxSize]);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function acceptedChunkSizeProvider(): iterable {
    yield 'lower bound 1M' => ['1M'];
    yield 'default 2M' => ['2M'];
    yield 'upper bound 25M' => ['25M'];
  }

  #[Test]
  #[DataProvider('acceptedChunkSizeProvider')]
  public function itAcceptsChunkSizeWithinRange(string $chunkSize): void {
    $settings = self::media([
      'maxSize' => '5M',
      'chunkSize' => $chunkSize,
    ]);

    $this->assertSame($chunkSize, $settings->getChunkSize());
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function rejectedChunkSizeProvider(): iterable {
    yield 'zero 0M' => ['0M'];
    yield 'below minimum 512k' => ['512k'];
    yield 'above maximum 26M' => ['26M'];
    yield 'far above maximum 50M' => ['50M'];
    yield 'invalid unit 5G' => ['5G'];
    yield 'non-numeric abc' => ['abc'];
  }

  #[Test]
  #[DataProvider('rejectedChunkSizeProvider')]
  public function itRejectsChunkSizeOutsideRangeOrMalformed(string $chunkSize): void {
    $this->expectException(InvalidChunkSizeException::class);

    self::media([
      'maxSize' => '5M',
      'chunkSize' => $chunkSize,
    ]);
  }

  #[Test]
  public function itThrowsExceptionExposingChunkSizeProperty(): void {
    $this->expectException(InvalidChunkSizeException::class);

    try {
      self::media([
        'maxSize' => '5M',
        'chunkSize' => '26M',
      ]);
    } catch (InvalidChunkSizeException $exception) {
      $this->assertSame('media.chunkSize', $exception->getProperty());

      throw $exception;
    }
  }

  #[Test]
  public function itRoundTripsAllowedFormatsThroughPayload(): void {
    $settings = self::media([
      'maxSize' => '5M',
      'allowedFormats' => 'png,jpeg',
    ]);

    $this->assertSame('png,jpeg', $settings->toPayload()['allowedFormats']);
  }

  #[Test]
  public function itDefaultsAllowedFormatsToAllWhenKeyMissing(): void {
    $settings = self::media([
      'maxSize' => '5M',
    ]);

    $this->assertSame('all', $settings->toPayload()['allowedFormats']);
  }

  #[Test]
  public function itResolvesAllMediaFormatsFromFullMask(): void {
    $settings = self::media([
      'maxSize' => '5M',
      'allowedFormats' => -1,
    ]);

    $this->assertSame('all', $settings->toPayload()['allowedFormats']);
  }

  #[Test]
  public function itResolvesAllowedFormatsFromMask(): void {
    $settings = self::media([
      'maxSize' => '5M',
      'allowedFormats' => 34,
    ]);

    $this->assertSame('jpeg,svg', $settings->toPayload()['allowedFormats']);
  }

  #[Test]
  public function itIgnoresUnknownBitsInAllowedFormatsMask(): void {
    $settings = self::media([
      'maxSize' => '5M',
      'allowedFormats' => (1 << 30) | 1,
    ]);

    $this->assertSame('png', $settings->toPayload()['allowedFormats']);
  }

  #[Test]
  public function itRejectsZeroAllowedFormatsMask(): void {
    $this->expectException(InvalidAllowedFormatsException::class);

    self::media([
      'maxSize' => '5M',
      'allowedFormats' => 0,
    ]);
  }

  #[Test]
  public function itRejectsMaskWithOnlyUnknownBits(): void {
    $this->expectException(InvalidAllowedFormatsException::class);

    self::media([
      'maxSize' => '5M',
      'allowedFormats' => 1 << 30,
    ]);
  }

  #[Test]
  public function itNamesAnUnknownFormat(): void {
    $this->expectExceptionObject(new InvalidAllowedFormatsException('Unknown format "jpge", "tif"'));

    self::media([
      'maxSize' => '5M',
      'allowedFormats' => 'png,jpge,tif',
    ]);
  }

  #[Test]
  public function everyOldNumberBecomesTheNamesItAllowed(): void {
    $names = ['png', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'bmp', 'ico', 'tga', 'heic', 'tiff'];

    foreach (\range(1, 2047) as $number) {
      $expected = \array_filter($names, static fn (int $position): bool => ($number & 1 << $position) !== 0, ARRAY_FILTER_USE_KEY);

      self::assertSame(\implode(',', $expected), MediaSettings::formats((string) $number)->toString());
    }
  }

  #[Test]
  #[TestWith(['PNG, jpeg,', 'png,jpeg'])]
  #[TestWith(['webp,png,webp', 'png,webp'])]
  #[TestWith(['jpg', 'jpeg'])]
  #[TestWith(['JPG, Jpeg,png', 'png,jpeg'])]
  #[TestWith([' ALL ', 'all'])]
  #[TestWith([' -1', 'all'])]
  #[TestWith([' 3 ', 'png,jpeg'])]
  #[TestWith(['2049', 'png'])]
  public function itForgivesHowTheFormatsAreWritten(string $value, string $expected): void {
    self::assertSame($expected, MediaSettings::formats($value)->toString());
  }

  #[Test]
  #[TestWith([''])]
  #[TestWith([' , '])]
  #[TestWith(['0'])]
  #[TestWith(['2048'])]
  public function itRejectsAValueThatAllowsNothing(string $value): void {
    $this->expectExceptionObject(new InvalidAllowedFormatsException('At least one allowed format is required'));

    MediaSettings::formats($value);
  }

  #[Test]
  public function itRejectsAnEmptyListOfNames(): void {
    $this->expectExceptionObject(new InvalidAllowedFormatsException('At least one allowed format is required'));

    self::media([
      'maxSize' => '5M',
      'allowedFormats' => '',
    ]);
  }

  #[Test]
  public function itThrowsExceptionExposingAllowedFormatsProperty(): void {
    $this->expectException(InvalidAllowedFormatsException::class);

    try {
      self::media([
        'maxSize' => '5M',
        'allowedFormats' => 0,
      ]);
    } catch (InvalidAllowedFormatsException $exception) {
      $this->assertSame('media.allowedFormats', $exception->getProperty());

      throw $exception;
    }
  }

  #[Test]
  public function itHoldsTheSixUploadRulesUnderTheMediaCategory(): void {
    $rules = [
      'maxSize' => '7M',
      'chunkSize' => '4M',
      'allowedFormats' => 'png',
      'allowOnlyPublicMedia' => true,
      'enableDeduplication' => false,
      'enableLicensing' => true,
    ];

    $settings = self::media([...$rules, 'compressionQuality' => 66]);

    $this->assertEquals([...$rules, 'allowedVideoFormats' => 'all'], $settings->toPayload());
    $this->assertSame(SettingCategory::from('media'), $settings->getSettingsCategory());
  }

  /**
   * @param array<string, mixed> $payload
   */
  private static function media(array $payload): mixed {
    return SettingCategory::from('media')->createSettingsCategoryRoot($payload);
  }
}
