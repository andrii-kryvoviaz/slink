<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem;

use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\StorageCacheInterface;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\HttpFoundation\File\File;

#[AsAlias(StorageInterface::class)]
#[AsAlias(StorageCacheInterface::class)]
final class StorageProxy implements StorageInterface, StorageCacheInterface {
  protected StorageInterface&StorageCacheInterface $storageProvider {
    get => $this->storageProviderLocator->get(
      StorageProvider::from($this->configurationProvider->get('storage.provider'))
    );
  }

  public function __construct(
    private readonly StorageProviderLocator $storageProviderLocator,
    private readonly ConfigurationProviderInterface $configurationProvider
  ) {
  }

  /**
   * @param File $file
   * @param string $fileName
   * @return void
   */
  public function upload(File $file, string $fileName): void {
    $this->storageProvider->upload($file, $fileName);
  }

  /**
   * @param string $fileName
   * @return string|null
   */
  public function readImage(string $fileName): ?string {
    return $this->storageProvider->readImage($fileName);
  }

  /**
   * @param string $fileName
   * @return void
   */
  public function delete(string $fileName): void {
    $this->storageProvider->delete($fileName);
  }

  /**
   * @param string $path
   * @return bool
   */
  public function exists(string $path): bool {
    return $this->storageProvider->exists($path);
  }

  /**
   * @param string $path
   * @param string $content
   * @return void
   */
  public function write(string $path, string $content): void {
    $this->storageProvider->write($path, $content);
  }

  /**
   * @param string $path
   * @return string|null
   */
  public function read(string $path): ?string {
    return $this->storageProvider->read($path);
  }

  public function readStream(string $fileName): FileStream {
    return $this->storageProvider->readStream($fileName);
  }

  public function fileSize(string $fileName): int {
    return $this->storageProvider->fileSize($fileName);
  }

  public function fileSizes(array $fileNames): array {
    return $this->storageProvider->fileSizes($fileNames);
  }

  public function readSource(string $fileName): FileSource {
    return $this->storageProvider->readSource($fileName);
  }

  public function cachePath(string $fileName): string {
    return $this->storageProvider->cachePath($fileName);
  }

  public function clearCache(): int {
    return $this->storageProvider->clearCache();
  }

  public function existsInCache(string $fileName): bool {
    return $this->storageProvider->existsInCache($fileName);
  }

  public function writeToCache(string $fileName, string $content): void {
    $this->storageProvider->writeToCache($fileName, $content);
  }

  public function readFromCache(string $fileName): ?string {
    return $this->storageProvider->readFromCache($fileName);
  }

  public function deleteFromCache(string $fileName): void {
    $this->storageProvider->deleteFromCache($fileName);
  }

  public static function getAlias(): string {
    return 'storage.proxy';
  }
}
