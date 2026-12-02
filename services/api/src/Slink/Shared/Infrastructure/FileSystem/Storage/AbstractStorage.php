<?php

namespace Slink\Shared\Infrastructure\FileSystem\Storage;

use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\Storage\DirectoryStorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\ObjectStorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StorageCacheInterface;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Infrastructure\Exception\NotFoundException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Service\ResetInterface;

#[AutoconfigureTag(StorageInterface::class)]
abstract class AbstractStorage implements StorageInterface, StorageCacheInterface, ResetInterface {
  /**
   * @var string
   */
  protected string $imageDir = 'images' {
    set {
      $this->imageDir = $value;
    }
    get {
      return $this->imageDir;
    }
  }
  /**
   * @var string
   */
  protected string $cacheDir = 'cache' {
    set {
      $this->cacheDir = $value;
    }
    get {
      return $this->cacheDir;
    }
  }
  /**
   *
   */
  private const string APP_DIRECTORY = 'slink';

  /**
   * @var string|null
   */
  private ?string $serverRoot = null;

  public function __construct(
    private readonly ConfigurationProviderInterface $configurationProvider
  ) {
    $this->init($configurationProvider);
  }

  /**
   * @param ConfigurationProviderInterface $configurationProvider
   * @return void
   */
  abstract function init(ConfigurationProviderInterface $configurationProvider): void;

  /**
   * @return void
   */
  public function reset(): void {
    $this->init($this->configurationProvider);
  }

  /**
   * @param string $serverRoot
   * @return void
   */
  protected function setServerRoot(string $serverRoot): void {
    $this->serverRoot = $serverRoot;
  }

  /**
   * @return string|null
   */
  private function getServerRoot(): ?string {
    return $this->serverRoot;
  }

  /**
   * @return string
   */
  private function getImageDir(): string {
    return $this->imageDir;
  }

  /**
   * @return string
   */
  private function getCacheDir(): string {
    return $this->cacheDir;
  }

  public function readImage(string $fileName): ?string {
    $path = $this->getPath($fileName);

    if (!$path) {
      return null;
    }

    return $this->read($path);
  }

  /**
   * @param ?string $fileName
   * @param bool $isCache
   * @return string|null
   */
  protected function getPath(?string $fileName = null, bool $isCache = false): ?string {
    if ($this instanceof ObjectStorageInterface) {
      return $fileName;
    }

    if ($this instanceof DirectoryStorageInterface) {
      return $this->handleDirectoryStorageProvider($fileName, $isCache);
    }

    return null;
  }

  private function handleDirectoryStorageProvider(?string $fileName = null, bool $isCache = false): ?string {
    if (!$this instanceof DirectoryStorageInterface) {
      return null;
    }

    $serverRoot = $this->getServerRoot();

    $path = $serverRoot
      ? [$serverRoot, self::APP_DIRECTORY]
      : [self::APP_DIRECTORY];

    $path[] = $isCache
      ? $this->getCacheDir()
      : $this->getImageDir();

    $absolutePath = implode('/', $path);

    if(!$this->exists($absolutePath)) {
      $this->mkdir($absolutePath);
    }

    if(!$fileName) {
      return $absolutePath;
    }

    return implode('/', [$absolutePath, $fileName]);
  }

  public function readSource(string $fileName): FileSource {
    return FileSource::fromStream($this->readStream($fileName));
  }

  public function fileSizes(array $fileNames): array {
    $sizes = [];
    foreach ($fileNames as $fileName) {
      try {
        $sizes[$fileName] = $this->fileSize($fileName);
      } catch (NotFoundException) {
        continue;
      }
    }
    return $sizes;
  }

  abstract public function clearCache(): int;

  abstract protected function deletePath(string $path): void;

  public function existsInCache(string $fileName): bool {
    $cachePath = $this->cachePath($fileName);
    return $this->exists($cachePath);
  }

  public function writeToCache(string $fileName, string $content): void {
    $cachePath = $this->cachePath($fileName);
    $this->write($cachePath, $content);
  }

  public function readFromCache(string $fileName): ?string {
    $cachePath = $this->cachePath($fileName);

    if (!$this->exists($cachePath)) {
      return null;
    }

    return $this->read($cachePath);
  }

  public function cachePath(string $fileName): string {
    if (strpbrk($fileName, '/\\') !== false || str_contains($fileName, '..')) {
      throw new \InvalidArgumentException('Cache file name must be a plain file name.');
    }

    return $this->getCacheDirPath() . '/' . $fileName;
  }

  public function deleteFromCache(string $fileName): void {
    $cachePath = $this->cachePath($fileName);

    if (!$this->exists($cachePath)) {
      return;
    }

    $this->deletePath($cachePath);
  }

  private function getCacheDirPath(): string {
    if ($this instanceof ObjectStorageInterface) {
      return $this->getCacheDir();
    }

    $serverRoot = $this->getServerRoot();
    $path = $serverRoot
      ? [$serverRoot, self::APP_DIRECTORY, $this->getCacheDir()]
      : [self::APP_DIRECTORY, $this->getCacheDir()];

    $absolutePath = implode('/', $path);

    if ($this instanceof DirectoryStorageInterface && !$this->exists($absolutePath)) {
      $this->mkdir($absolutePath);
    }

    return $absolutePath;
  }
}
