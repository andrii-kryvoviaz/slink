<?php

declare(strict_types=1);

namespace Slink\Storage\Infrastructure\Provider;

use Icewind\SMB\Exception\ConnectException;
use Icewind\SMB\Exception\DependencyException;
use Icewind\SMB\Exception\NotFoundException;
use Icewind\SMB\IShare;
use Slink\Settings\Domain\Exception\SmbHostNotConfiguredException;
use Slink\Settings\Domain\Exception\SmbShareNotConfiguredException;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Settings\Domain\ValueObject\Storage\SmbStorageSettings;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Storage\Domain\Exception\SmbConfigurationIncompleteException;
use Slink\Storage\Domain\Service\StorageUsageProviderInterface;
use Slink\Storage\Domain\ValueObject\StorageUsage;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(StorageProvider::SmbShare->value)]
final readonly class SmbStorageUsageProvider implements StorageUsageProviderInterface {
  public function __construct(
    private ConfigurationProviderInterface $configurationProvider,
    private SmbShareFactoryInterface $shareFactory = new SmbShareFactory()
  ) {
  }
  
  public function getUsage(): StorageUsage {
    if (!$this->configurationProvider->has('storage.adapter.smb.username')) {
      throw new SmbConfigurationIncompleteException();
    }
    
    try {
      $share = $this->shareFactory->create(SmbStorageSettings::fromConfig($this->configurationProvider));
      $slinkPath = $this->configurationProvider->get('storage.adapter.path') ?? 'slink';
      
      if (!$this->directoryExists($share, $slinkPath)) {
        return new StorageUsage(
          provider: StorageProvider::SmbShare->value,
          usedBytes: 0,
          totalBytes: null,
          fileCount: 0,
          cacheBytes: 0,
          cacheFileCount: 0
        );
      }
      
      [$usedBytes, $fileCount] = $this->calculateDirectoryUsage($share, $slinkPath);
      
      $cacheDir = rtrim($slinkPath, '/') . '/cache';
      [$cacheBytes, $cacheFileCount] = $this->directoryExists($share, $cacheDir)
        ? $this->calculateDirectoryUsage($share, $cacheDir)
        : [0, 0];
      
      return new StorageUsage(
        provider: StorageProvider::SmbShare->value,
        usedBytes: $usedBytes,
        totalBytes: null,
        fileCount: $fileCount,
        cacheBytes: $cacheBytes,
        cacheFileCount: $cacheFileCount
      );
    } catch (SmbHostNotConfiguredException|SmbShareNotConfiguredException) {
      throw new SmbConfigurationIncompleteException();
    } catch (DependencyException $e) {
      throw new SmbConfigurationIncompleteException('SMB client dependency error: ' . $e->getMessage());
    } catch (ConnectException $e) {
      throw new SmbConfigurationIncompleteException('SMB connection failed: ' . $e->getMessage());
    }
  }
  
  private function directoryExists(IShare $share, string $path): bool {
    try {
      $share->stat($path);
      return true;
    } catch (NotFoundException) {
      return false;
    }
  }
  
  /**
   * @return array{int, int}
   */
  private function calculateDirectoryUsage(IShare $share, string $path): array {
    $totalSize = 0;
    $fileCount = 0;
    
    $this->traverseDirectory($share, $path, $totalSize, $fileCount);
    
    return [$totalSize, $fileCount];
  }
  
  private function traverseDirectory(IShare $share, string $path, int &$totalSize, int &$fileCount): void {
    try {
      $contents = $share->dir($path);
      
      foreach ($contents as $item) {
        if ($item->getName() === '.' || $item->getName() === '..') {
          continue;
        }
        
        $itemPath = rtrim($path, '/') . '/' . $item->getName();
        
        if ($item->isDirectory()) {
          $this->traverseDirectory($share, $itemPath, $totalSize, $fileCount);
        } else {
          $totalSize += $item->getSize();
          $fileCount++;
        }
      }
    } catch (NotFoundException) {
    }
  }
}
