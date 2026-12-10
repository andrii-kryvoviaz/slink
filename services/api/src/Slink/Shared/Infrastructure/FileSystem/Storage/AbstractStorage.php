<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Storage;

use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Infrastructure\FileSystem\ProviderInterface;
use Symfony\Contracts\Service\ResetInterface;

abstract class AbstractStorage implements ProviderInterface, ResetInterface {
  protected string $imageDir = 'images';

  protected string $cacheDir = 'cache';

  private const string APP_DIRECTORY = 'slink';

  private ?string $serverRoot = null;

  public function __construct(
    private readonly ConfigurationProviderInterface $configurationProvider
  ) {
    $this->init($configurationProvider);
  }

  abstract function init(ConfigurationProviderInterface $configurationProvider): void;

  public function reset(): void {
    $this->init($this->configurationProvider);
  }

  protected function setServerRoot(string $serverRoot): void {
    $this->serverRoot = $serverRoot;
  }

  protected function directory(Area $area): string {
    $segments = [self::APP_DIRECTORY, $this->name($area)];

    if ($this->serverRoot) {
      array_unshift($segments, $this->serverRoot);
    }

    return implode('/', $segments);
  }

  protected function name(Area $area): string {
    return match ($area) {
      Area::Images => $this->imageDir,
      Area::Cache => $this->cacheDir,
    };
  }
}
