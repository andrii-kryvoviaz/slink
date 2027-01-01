<?php

declare(strict_types=1);

namespace Slink\Settings\Domain\ValueObject\Public;

use Slink\Media\Domain\Format\Alias;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\Target;
use Slink\Shared\Domain\Attribute\Marks;
use Slink\Shared\Infrastructure\Attribute\Groups;

#[Groups(['public'])]
final readonly class PublicMediaSettings {
  /**
   * @param list<string> $allowedMimeTypes
   * @param list<string> $allowedFormatLabels
   * @param list<array{value: string, label: string, type: string, extensions: list<string>, mimeTypes: list<string>, target: array{label: string, lossy: bool, animated: bool}|null}> $formats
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

    #[Groups(['public'])]
    public array $formats = [],
  ) {}

  /**
   * @param array<string, mixed> $settings
   * @param list<Format> $allowed
   * @param list<Format> $known
   */
  public static function fromArray(array $settings, array $allowed, array $known): self {
    return new self(
      $settings['enableLicensing'] ?? false,
      $settings['allowOnlyPublicMedia'] ?? false,
      $settings['maxSize'] ?? '15M',
      $settings['chunkSize'] ?? '2M',
      array_merge(...array_map(static fn (Format $format): array => $format->mimeTypes(), $allowed)),
      array_map(static fn (Format $format): string => $format->label(), $allowed),
      array_map(self::describe(...), $known),
    );
  }

  /**
   * @return array{value: string, label: string, type: string, extensions: list<string>, mimeTypes: list<string>, target: array{label: string, lossy: bool, animated: bool}|null}
   */
  private static function describe(Format $format): array {
    return [
      'value' => (string) $format->value,
      'label' => $format->label(),
      'type' => $format->type()->value,
      'extensions' => Alias::names($format),
      'mimeTypes' => $format->mimeTypes(),
      'target' => self::target($format),
    ];
  }

  /**
   * @return array{label: string, lossy: bool, animated: bool}|null
   */
  private static function target(Format $format): ?array {
    $marks = Marks::of($format);

    if (!$marks->has(Target::class)) {
      return null;
    }

    $target = $marks->get(Target::class);

    return ['label' => $target->label, 'lossy' => $target->lossy, 'animated' => $target->animated];
  }
}
