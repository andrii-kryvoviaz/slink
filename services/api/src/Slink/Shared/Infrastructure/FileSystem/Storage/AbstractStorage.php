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

  public function __construct(
    protected readonly ConfigurationProviderInterface $configurationProvider
  ) {
  }

  protected function directory(Area $area): string {
    return self::APP_DIRECTORY . '/' . $this->name($area);
  }

  protected function name(Area $area): string {
    return match ($area) {
      Area::Images => $this->imageDir,
      Area::Cache => $this->cacheDir,
    };
  }
}
