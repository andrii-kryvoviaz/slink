<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Storage;

use Icewind\SMB\BasicAuth;
use Icewind\SMB\Exception\DependencyException;
use Icewind\SMB\IShare;
use Icewind\SMB\ServerFactory;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Infrastructure\FileSystem\Store\SmbStore;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(StorageProvider::SmbShare->value)]
final class SmbStorage extends AbstractStorage {
  private IShare $share;
  
  /**
   * @param ConfigurationProviderInterface $configurationProvider
   * @return void
   * @throws DependencyException
   */
  #[\Override]
  function init(ConfigurationProviderInterface $configurationProvider): void {
    $config = $configurationProvider->get('storage.adapter.smb');
    
    [
      'host' => $host,
      'share' => $share,
      'username' => $username,
      'password' => $password
    ] = $config;
    
    $workgroup = $config['workgroup'] ?? 'workgroup';
    
    $basicAuth = new BasicAuth(
      username: $username,
      workgroup: $workgroup,
      password: $password,
    );
    
    $smbClientServer = new ServerFactory()->createServer($host, $basicAuth);
    $this->share = $smbClientServer->getShare($share);
  }
  
  public function store(Area $area): StoreInterface {
    return new SmbStore($this->share, $this->directory($area));
  }
}
