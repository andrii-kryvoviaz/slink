<?php

declare(strict_types=1);

namespace Slink\Settings\Domain\ValueObject\Image;

use Slink\Settings\Domain\Enum\SettingCategory;
use Slink\Settings\Domain\ValueObject\AbstractSettingsValueObject;

final readonly class ImageSettings extends AbstractSettingsValueObject {
  /**
   * @param bool $stripExifMetadata
   * @param int $compressionQuality
   * @param string|null $targetFormat
   * @param bool $forceFormatConversion
   * @param bool $convertAnimatedImages
   */
  private function __construct(
    private bool $stripExifMetadata,
    private int $compressionQuality,
    private ?string $targetFormat,
    private bool $forceFormatConversion,
    private bool $convertAnimatedImages,
  ) {
  }

  /**
   * @inheritDoc
   */
  public function toPayload(): array {
    return [
      'stripExifMetadata' => $this->stripExifMetadata,
      'compressionQuality' => $this->compressionQuality,
      'targetFormat' => $this->targetFormat,
      'forceFormatConversion' => $this->forceFormatConversion,
      'convertAnimatedImages' => $this->convertAnimatedImages,
    ];
  }

  /**
   * @inheritDoc
   */
  public static function fromPayload(array $payload): static {
    return new self(
      $payload['stripExifMetadata'] ?? true,
      $payload['compressionQuality'] ?? 80,
      $payload['targetFormat'] ?? null,
      $payload['forceFormatConversion'] ?? false,
      $payload['convertAnimatedImages'] ?? false,
    );
  }

  /**
   * @inheritDoc
   */
  function getSettingsCategory(): SettingCategory {
    return SettingCategory::Image;
  }

  /**
   * @return bool
   */
  public function isStripExifMetadata(): bool {
    return $this->stripExifMetadata;
  }

  /**
   * @return int
   */
  public function getCompressionQuality(): int {
    return $this->compressionQuality;
  }

  /**
   * @return bool
   */
  public function isForceFormatConversion(): bool {
    return $this->forceFormatConversion;
  }

  /**
   * @return string|null
   */
  public function getTargetFormat(): ?string {
    return $this->targetFormat;
  }

  /**
   * @return bool
   */
  public function isConvertAnimatedImages(): bool {
    return $this->convertAnimatedImages;
  }
}
