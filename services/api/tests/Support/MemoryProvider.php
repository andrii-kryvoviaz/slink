<?php

declare(strict_types=1);

namespace Tests\Support;

use Slink\Settings\Application\Service\SettingsService;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;

/**
 * @implements ConfigurationProviderInterface<SettingsService>
 */
final readonly class MemoryProvider implements ConfigurationProviderInterface {
  /**
   * @var array<string, mixed>
   */
  private array $settings;

  /**
   * @param array<string, mixed> $settings
   */
  public function __construct(array $settings = []) {
    $nested = [];

    foreach ($settings as $key => $value) {
      $entry = &$nested;

      foreach (explode('.', $key) as $part) {
        $entry = &$entry[$part];
      }

      $entry = $value;
      unset($entry);
    }

    $this->settings = $nested;
  }

  #[\Override]
  public function get(string $key): mixed {
    $value = $this->settings;

    foreach (explode('.', $key) as $part) {
      if (!is_array($value) || !array_key_exists($part, $value)) {
        return null;
      }

      $value = $value[$part];
    }

    return $value;
  }

  #[\Override]
  public function has(string $key): bool {
    return $this->get($key) !== null;
  }

  #[\Override]
  public function all(): array {
    return $this->settings;
  }
}
