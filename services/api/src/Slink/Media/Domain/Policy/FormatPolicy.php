<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Policy;

use Slink\Media\Domain\Exception\UnsupportedMediaTypeException;
use Slink\Media\Domain\Format\AllowedFormats;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\KnownFormats;
use Slink\Media\Domain\Format\Setting;
use Slink\Media\Domain\ValueObject\Upload;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\Attribute\Marks;

final readonly class FormatPolicy implements UploadPolicy {
  /**
   * @param ConfigurationProviderInterface<SettingsService> $configurationProvider
   */
  public function __construct(
    private KnownFormats $formats,
    private ConfigurationProviderInterface $configurationProvider,
  ) {
  }

  public function check(Upload $upload): void {
    if (!in_array($upload->format, $this->of($upload->format::class), true)) {
      throw new UnsupportedMediaTypeException($upload->mimeType);
    }
  }

  /**
   * @return list<Format>
   */
  public function allowed(): array {
    $allowed = [];

    foreach ($this->formats->families() as $family) {
      $allowed = [...$allowed, ...$this->of($family)];
    }

    return $allowed;
  }

  /**
   * @param class-string<Format> $family
   * @return list<Format>
   */
  private function of(string $family): array {
    $setting = Marks::on($family)->get(Setting::class)->key;

    return $family::allowedBy(AllowedFormats::of((string) $this->configurationProvider->get($setting)));
  }
}
