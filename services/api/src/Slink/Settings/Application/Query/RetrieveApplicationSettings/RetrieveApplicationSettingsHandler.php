<?php

declare(strict_types=1);

namespace Slink\Settings\Application\Query\RetrieveApplicationSettings;

use Slink\Media\Domain\Format\ImageFormat;
use Slink\Settings\Application\Service\SettingsService;
use Slink\Shared\Application\Query\QueryHandlerInterface;

final readonly class RetrieveApplicationSettingsHandler implements QueryHandlerInterface {
  public function __construct(
    private SettingsService $settingsService,
  ) {
  }
  
  /**
   * @param RetrieveApplicationSettingsQuery $query
   * @return mixed
   */
  public function __invoke(RetrieveApplicationSettingsQuery $query): mixed {
    $settingsKey = $query->getKey();
    
    if ($settingsKey === null) {
      return [
        ...$this->settingsService->all(),
        'meta' => [
          'mediaFormats' => $this->mediaFormatRegistry(),
        ],
      ];
    }

    $settingsValue = $this->find($settingsKey);

    if (is_array($settingsValue)) {
      return $settingsValue;
    }

    return [
      $settingsKey => $settingsValue,
    ];
  }

  private function find(string $key): mixed {
    $value = $this->settingsService->all();

    foreach (explode('.', $key) as $part) {
      if (!is_array($value) || !isset($value[$part])) {
        return $this->settingsService->get($key);
      }

      $value = $value[$part];
    }

    return $value;
  }

  /**
   * @return list<array{value: string, label: string}>
   */
  private function mediaFormatRegistry(): array {
    return array_map(
      static fn (ImageFormat $format): array => [
        'value' => $format->value,
        'label' => $format->label(),
      ],
      ImageFormat::cases(),
    );
  }
}