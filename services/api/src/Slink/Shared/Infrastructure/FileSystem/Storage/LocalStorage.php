<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Storage;

use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\RenamableInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Infrastructure\Exception\Storage\LocalStorageException;
use Slink\Shared\Infrastructure\FileSystem\ProviderInterface;
use Slink\Shared\Infrastructure\FileSystem\Store\LocalStore;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\Service\ResetInterface;

#[AsTaggedItem(StorageProvider::Local->value)]
final class LocalStorage implements ProviderInterface, RenamableInterface, ResetInterface {
  private ?string $root = null;

  public function __construct(
    private readonly ConfigurationProviderInterface $configurationProvider,
  ) {
  }

  public function reset(): void {
    $this->root = null;
  }

  public function store(Area $area): StoreInterface {
    return new LocalStore($this->locate($area->path()));
  }

  public function rename(string $from, string $to): void {
    $source = $this->locate($from);
    $target = $this->locate($to);

    if (\is_link($source) || !\is_dir($source) || !$this->vacant($target)) {
      return;
    }

    if (!@\rename($source, $target)) {
      throw LocalStorageException::unableToRename($source, $target);
    }
  }

  private function locate(string $path): string {
    $this->root ??= $this->configurationProvider->get('storage.adapter.local.dir');

    return $this->root . '/' . $path;
  }

  private function vacant(string $path): bool {
    if (\is_link($path)) {
      return false;
    }

    if (!\file_exists($path)) {
      return true;
    }

    return \is_dir($path) && !new \FilesystemIterator($path)->valid();
  }
}
