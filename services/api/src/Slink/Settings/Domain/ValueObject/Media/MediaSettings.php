<?php

declare(strict_types=1);

namespace Slink\Settings\Domain\ValueObject\Media;

use Slink\Media\Domain\Format\AllowedFormats;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\Exception\InvalidAllowedFormatsException;
use Slink\Settings\Domain\Exception\InvalidChunkSizeException;
use Slink\Settings\Domain\Exception\InvalidImageMaxSizeException;
use Slink\Settings\Domain\ValueObject\AbstractSettingsValueObject;

final readonly class MediaSettings extends AbstractSettingsValueObject {
  private const int MIN_CHUNK_SIZE_BYTES = 1 * 1024 * 1024;
  private const int MAX_CHUNK_SIZE_BYTES = 25 * 1024 * 1024;

  /**
   * @param string $maxSize
   * @param string $chunkSize
   * @param int $allowedFormats
   * @param bool $allowOnlyPublicMedia
   * @param bool $enableDeduplication
   * @param bool $enableLicensing
   */
  private function __construct(
    private string $maxSize,
    private string $chunkSize,
    private int $allowedFormats,
    private bool $allowOnlyPublicMedia,
    private bool $enableDeduplication,
    private bool $enableLicensing,
  ) {
    if (!preg_match('/^(\d+)([kM])$/', $maxSize)) {
      throw new InvalidImageMaxSizeException();
    }

    if ((int) $maxSize < 0) {
      throw new InvalidImageMaxSizeException('Max size cannot be less than 0');
    }

    if ((int) $maxSize > 1000) {
      throw new InvalidImageMaxSizeException('Max size cannot be greater than 1000');
    }

    if (!preg_match('/^(\d+)([kM])$/', $chunkSize)) {
      throw new InvalidChunkSizeException();
    }

    $chunkSizeBytes = convertSizeToBytes($chunkSize);

    if ($chunkSizeBytes < self::MIN_CHUNK_SIZE_BYTES) {
      throw new InvalidChunkSizeException('Chunk size cannot be smaller than 1M');
    }

    if ($chunkSizeBytes > self::MAX_CHUNK_SIZE_BYTES) {
      throw new InvalidChunkSizeException('Chunk size cannot be greater than 25M');
    }

    if (ImageFormat::allowedBy(AllowedFormats::of((string) $allowedFormats)) === []) {
      throw new InvalidAllowedFormatsException('At least one allowed format is required');
    }
  }

  /**
   * @inheritDoc
   */
  public function toPayload(): array {
    return [
      'maxSize' => $this->maxSize,
      'chunkSize' => $this->chunkSize,
      'allowedFormats' => $this->allowedFormats,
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
      $payload['allowedFormats'] ?? -1,
      $payload['allowOnlyPublicMedia'] ?? false,
      $payload['enableDeduplication'] ?? true,
      $payload['enableLicensing'] ?? false,
    );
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
   * @return list<string>
   */
  public function getAllowedFormats(): array {
    return array_map(
      static fn (ImageFormat $format): string => $format->value,
      ImageFormat::allowedBy(AllowedFormats::of((string) $this->allowedFormats)),
    );
  }

  /**
   * @return list<string>
   */
  public function getAllowedMimeTypes(): array {
    return array_merge(...array_map(
      static fn (ImageFormat $format): array => $format->mimeTypes(),
      ImageFormat::allowedBy(AllowedFormats::of((string) $this->allowedFormats)),
    ));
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
