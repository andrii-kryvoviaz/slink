<?php

declare(strict_types=1);

namespace Slink\Settings\Domain\ValueObject\Media;

use Slink\Media\Domain\Format\Alias;
use Slink\Media\Domain\Format\AllowedFormats;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\Exception\InvalidAllowedFormatsException;
use Slink\Settings\Domain\Exception\InvalidChunkSizeException;
use Slink\Settings\Domain\Exception\InvalidMaxSizeException;
use Slink\Settings\Domain\ValueObject\AbstractSettingsValueObject;
use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\Shared\Domain\ValueObject\Size;

final readonly class MediaSettings extends AbstractSettingsValueObject {
  private const int MAX_SIZE_BYTES = 10 * 1024 * 1024 * 1024;
  private const int MIN_CHUNK_SIZE_BYTES = 1 * 1024 * 1024;
  private const int MAX_CHUNK_SIZE_BYTES = 25 * 1024 * 1024;

  /**
   * @param string $maxSize
   * @param string $chunkSize
   * @param AllowedFormats $allowedFormats
   * @param AllowedFormats $allowedVideoFormats
   * @param bool $allowOnlyPublicMedia
   * @param bool $enableDeduplication
   * @param bool $enableLicensing
   */
  private function __construct(
    private string $maxSize,
    private string $chunkSize,
    private AllowedFormats $allowedFormats,
    private AllowedFormats $allowedVideoFormats,
    private bool $allowOnlyPublicMedia,
    private bool $enableDeduplication,
    private bool $enableLicensing,
  ) {
    if (!preg_match('/^(\d+)([kM])$/', $maxSize)) {
      throw new InvalidMaxSizeException();
    }

    self::maxSize($maxSize);

    if (!preg_match('/^(\d+)([kM])$/', $chunkSize)) {
      throw new InvalidChunkSizeException();
    }

    self::chunkSize($chunkSize);
  }

  /**
   * @inheritDoc
   */
  public function toPayload(): array {
    return [
      'maxSize' => $this->maxSize,
      'chunkSize' => $this->chunkSize,
      'allowedFormats' => $this->allowedFormats->toString(),
      'allowedVideoFormats' => $this->allowedVideoFormats->toString(),
      'allowOnlyPublicMedia' => $this->allowOnlyPublicMedia,
      'enableDeduplication' => $this->enableDeduplication,
      'enableLicensing' => $this->enableLicensing,
    ];
  }

  /**
   * @inheritDoc
   */
  public static function fromPayload(array $payload): static {
    return new self(
      $payload['maxSize'],
      $payload['chunkSize'] ?? '2M',
      self::formats((string) ($payload['allowedFormats'] ?? 'all')),
      self::videoFormats((string) ($payload['allowedVideoFormats'] ?? 'all')),
      $payload['allowOnlyPublicMedia'] ?? false,
      $payload['enableDeduplication'] ?? true,
      $payload['enableLicensing'] ?? false,
    );
  }

  /**
   * @throws InvalidMaxSizeException
   * @throws InvalidValueObjectException
   */
  public static function maxSize(string $value): string {
    $size = Size::parse($value);

    if ($size->bytes === 0) {
      throw new InvalidMaxSizeException('Max size must be greater than 0');
    }

    if ($size->bytes > self::MAX_SIZE_BYTES) {
      throw new InvalidMaxSizeException('Max size cannot be greater than 10G');
    }

    return $size->toString();
  }

  /**
   * @throws InvalidChunkSizeException
   * @throws InvalidValueObjectException
   */
  public static function chunkSize(string $value): string {
    $size = Size::parse($value);

    if ($size->bytes < self::MIN_CHUNK_SIZE_BYTES) {
      throw new InvalidChunkSizeException('Chunk size cannot be smaller than 1M');
    }

    if ($size->bytes > self::MAX_CHUNK_SIZE_BYTES) {
      throw new InvalidChunkSizeException('Chunk size cannot be greater than 25M');
    }

    return $size->toString();
  }

  /**
   * @throws InvalidAllowedFormatsException
   */
  public static function videoFormats(string $value): AllowedFormats {
    return self::parse(VideoFormat::class, $value, 'media.allowedVideoFormats');
  }

  /**
   * @throws InvalidAllowedFormatsException
   */
  public static function formats(string $value): AllowedFormats {
    return self::parse(ImageFormat::class, $value, 'media.allowedFormats');
  }

  /**
   * @param class-string<Format> $family
   * @throws InvalidAllowedFormatsException
   */
  private static function parse(string $family, string $value, string $property): AllowedFormats {
    $names = array_filter(
      array_map(trim(...), explode(',', strtolower($value))),
      static fn (string $name): bool => $name !== '',
    );
    $text = implode(',', array_map(
      static fn (string $name): string => (string) (Alias::find($family, $name)->value ?? $name),
      $names,
    ));
    $formats = AllowedFormats::of($text);

    if ($formats->toString() === 'all') {
      return $formats;
    }

    $unknown = array_filter($names, static fn (string $name): bool => Alias::find($family, $name) === null);

    if ($unknown !== [] && !is_numeric($text)) {
      throw new InvalidAllowedFormatsException(sprintf('Unknown format "%s"', implode('", "', $unknown)), $property);
    }

    $allowed = $family::allowedBy($formats);

    if ($allowed === []) {
      throw new InvalidAllowedFormatsException('At least one allowed format is required', $property);
    }

    return AllowedFormats::of(implode(',', array_column($allowed, 'value')));
  }

  /**
   * @inheritDoc
   */
  function getSettingsCategory(): SettingCategory {
    return SettingCategory::Media;
  }

  /**
   * @return string
   */
  public function getMaxSize(): string {
    return $this->maxSize;
  }

  /**
   * @return string
   */
  public function getChunkSize(): string {
    return $this->chunkSize;
  }

  /**
   * @return bool
   */
  public function isEnableDeduplication(): bool {
    return $this->enableDeduplication;
  }

  /**
   * @return bool
   */
  public function isEnableLicensing(): bool {
    return $this->enableLicensing;
  }
}
