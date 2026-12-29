<?php

declare(strict_types=1);

namespace Slink\Settings\Domain\ValueObject\Public;

use Slink\Media\Domain\Format\Format;
use Slink\Shared\Infrastructure\Attribute\Groups;

#[Groups(['public'])]
final readonly class PublicMediaSettings {
  /**
   * @param list<string> $allowedMimeTypes
   * @param list<string> $allowedFormatLabels
   */
  public function __construct(
    #[Groups(['public'])]
    public bool $enableLicensing = false,

    #[Groups(['public'])]
    public bool $allowOnlyPublicMedia = false,

    #[Groups(['public'])]
    public string $maxSize = '15M',

    #[Groups(['public'])]
    public string $chunkSize = '2M',

    #[Groups(['public'])]
    public array $allowedMimeTypes = [],

    #[Groups(['public'])]
    public array $allowedFormatLabels = [],
  ) {}

  /**
   * @param array<string, mixed> $settings
   * @param list<Format> $formats
   */
  public static function fromArray(array $settings, array $formats): self {
    return new self(
      $settings['enableLicensing'] ?? false,
      $settings['allowOnlyPublicMedia'] ?? false,
      $settings['maxSize'] ?? '15M',
      $settings['chunkSize'] ?? '2M',
      array_merge(...array_map(static fn (Format $format): array => $format->mimeTypes(), $formats)),
      array_map(static fn (Format $format): string => $format->label(), $formats),
    );
  }
}
