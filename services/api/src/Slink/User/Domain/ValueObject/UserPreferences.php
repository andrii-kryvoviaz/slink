<?php

declare(strict_types=1);

namespace Slink\User\Domain\ValueObject;

use Slink\Media\Domain\Enum\License;
use Slink\Shared\Domain\ValueObject\AbstractCompoundValueObject;
use Slink\User\Domain\Enum\DefaultVisibility;
use Slink\User\Domain\Enum\DisplayLanguage;
use Slink\User\Domain\Enum\DisplayTheme;
use Slink\User\Domain\Enum\ExifMetadataPreference;
use Slink\User\Domain\Enum\LandingPage;

final readonly class UserPreferences extends AbstractCompoundValueObject {
  private const array LEGACY_KEYS = [
    'image.defaultVisibility' => 'media.defaultVisibility',
    'image.externalUploadAutoPublish' => 'media.externalUploadAutoPublish',
  ];

  /**
   * @param array<string, string|bool|null> $data
   */
  private function __construct(
    private array $data = [],
  ) {}

  public static function empty(): self {
    return new self();
  }

  public function getDefaultLicense(): License {
    return isset($this->data['license.default']) && is_string($this->data['license.default'])
      ? License::tryFrom($this->data['license.default']) ?? License::AllRightsReserved
      : License::AllRightsReserved;
  }

  public function getDefaultLandingPage(): ?LandingPage {
    return isset($this->data['navigation.landingPage']) && is_string($this->data['navigation.landingPage'])
      ? LandingPage::tryFrom($this->data['navigation.landingPage'])
      : null;
  }

  public function getDefaultVisibility(): ?DefaultVisibility {
    return isset($this->data['media.defaultVisibility']) && is_string($this->data['media.defaultVisibility'])
      ? DefaultVisibility::tryFrom($this->data['media.defaultVisibility'])
      : null;
  }

  public function withDefaultVisibility(?DefaultVisibility $visibility): self {
    return new self([...$this->data, 'media.defaultVisibility' => $visibility?->value]);
  }

  public function resolveVisibility(bool $requested): bool {
    return $this->getDefaultVisibility()?->isPublic() ?? $requested;
  }

  public function getDisplayLanguage(): ?DisplayLanguage {
    return isset($this->data['display.language']) && is_string($this->data['display.language'])
      ? DisplayLanguage::tryFrom($this->data['display.language'])
      : null;
  }

  public function withDisplayLanguage(?DisplayLanguage $language): self {
    return new self([...$this->data, 'display.language' => $language?->value]);
  }

  public function getDisplayTheme(): ?DisplayTheme {
    return isset($this->data['display.theme']) && is_string($this->data['display.theme'])
      ? DisplayTheme::tryFrom($this->data['display.theme'])
      : null;
  }

  public function withDisplayTheme(?DisplayTheme $theme): self {
    return new self([...$this->data, 'display.theme' => $theme?->value]);
  }

  public function getExternalUploadAutoPublish(): bool {
    return (bool) ($this->data['media.externalUploadAutoPublish'] ?? false);
  }

  public function getExifMetadataPreference(): ExifMetadataPreference {
    return isset($this->data['image.stripExifMetadataOverride']) && is_string($this->data['image.stripExifMetadataOverride'])
      ? ExifMetadataPreference::tryFrom($this->data['image.stripExifMetadataOverride']) ?? ExifMetadataPreference::Default
      : ExifMetadataPreference::Default;
  }

  /**
   * @param array<string, string|bool|null> $payload
   */
  public function applyChanges(array $payload): self {
    return new self([...$this->data, ...array_filter($payload, fn($v) => $v !== null)]);
  }

  /**
   * @return array<string, string|bool|null>
   */
  public function toPayload(): array {
    return $this->data;
  }

  /**
   * @param array<string, string|bool|null> $payload
   */
  public static function fromPayload(array $payload): static {
    foreach (self::LEGACY_KEYS as $legacy => $key) {
      if (!array_key_exists($legacy, $payload)) {
        continue;
      }

      if (!array_key_exists($key, $payload)) {
        $payload[$key] = $payload[$legacy];
      }

      unset($payload[$legacy]);
    }

    return new self($payload);
  }
}
