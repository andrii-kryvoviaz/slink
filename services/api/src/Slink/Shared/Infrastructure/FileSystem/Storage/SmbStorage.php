<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Storage;

use Icewind\SMB\BasicAuth;
use Icewind\SMB\Exception\DependencyException;
use Icewind\SMB\IShare;
use Icewind\SMB\ServerFactory;
use Icewind\SMB\System;
use Icewind\SMB\Wrapped\Server;
use Slink\Settings\Domain\ValueObject\Storage\SmbStorageSettings;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Infrastructure\FileSystem\Smb\Client;
use Slink\Shared\Infrastructure\FileSystem\Smb\Reader;
use Slink\Shared\Infrastructure\FileSystem\Store\SmbStore;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(StorageProvider::SmbShare->value)]
final class SmbStorage extends AbstractStorage {
  private ?IShare $share = null;

  private ?Reader $reader = null;

  public function reset(): void {
    $this->share = null;
    $this->reader = null;
  }

  /**
   * @throws DependencyException
   */
  public function store(Area $area): StoreInterface {
    $this->share ??= $this->connect();

    return new SmbStore($this->share, $this->directory($area), $this->reader);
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
