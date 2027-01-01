<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Storage;

use Icewind\SMB\BasicAuth;
use Icewind\SMB\Exception\DependencyException;
use Icewind\SMB\Exception\NotFoundException;
use Icewind\SMB\IFileInfo;
use Icewind\SMB\IShare;
use Icewind\SMB\ServerFactory;
use Icewind\SMB\System;
use Icewind\SMB\Wrapped\Server;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Settings\Domain\ValueObject\Storage\SmbStorageSettings;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\RenamableInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Infrastructure\Exception\Storage\SmbStorageException;
use Slink\Shared\Infrastructure\FileSystem\ProviderInterface;
use Slink\Shared\Infrastructure\FileSystem\Smb\Client;
use Slink\Shared\Infrastructure\FileSystem\Smb\Reader;
use Slink\Shared\Infrastructure\FileSystem\Store\SmbStore;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\Service\ResetInterface;

#[AsTaggedItem(StorageProvider::SmbShare->value)]
final class SmbStorage implements ProviderInterface, RenamableInterface, ResetInterface {
  private ?IShare $share = null;

  private ?Reader $reader = null;

  public function __construct(
    private readonly ConfigurationProviderInterface $configurationProvider,
  ) {
  }

  public function reset(): void {
    $this->share = null;
    $this->reader = null;
  }

  /**
   * @throws DependencyException
   */
  public function store(Area $area): StoreInterface {
    $this->share ??= $this->connect();

    return new SmbStore($this->share, $area->path(), $this->reader);
  }

  /**
   * @throws DependencyException
   * @throws SmbStorageException
   */
  public function rename(string $from, string $to): void {
    $this->share ??= $this->connect();

    try {
      $this->move($this->share, $from, $to);
    } catch (\Throwable $failure) {
      throw SmbStorageException::unableToRename($from, $to, $failure);
    }
  }

  private function move(IShare $share, string $from, string $to): void {
    $source = $this->find($share, $from);

    if ($source === null || !$source->isDirectory()) {
      return;
    }

    $target = $this->find($share, $to);

    if ($target === null) {
      $share->rename($from, $to);

      return;
    }

    if ($this->vacant($share, $target)) {
      $share->rmdir($to);
      $share->rename($from, $to);
    }
  }

  private function find(IShare $share, string $path): ?IFileInfo {
    try {
      return $share->stat($path);
    } catch (NotFoundException) {
      return null;
    }
  }

  private function vacant(IShare $share, IFileInfo $target): bool {
    return $target->isDirectory() && $share->dir($target->getPath()) === [];
  }

  /**
   * @throws DependencyException
   */
  private function connect(): IShare {
    $settings = SmbStorageSettings::fromConfig($this->configurationProvider);

    $basicAuth = new BasicAuth(
      username: $settings->getUsername(),
      workgroup: $settings->getWorkgroup(),
      password: $settings->getPassword(),
    );

    $server = new ServerFactory()->createServer($settings->getHost(), $basicAuth);

    if ($server instanceof Server) {
      $this->reader = new Client($server, $settings->getShare(), new System());
    }

    return $server->getShare($settings->getShare());
  }
}
