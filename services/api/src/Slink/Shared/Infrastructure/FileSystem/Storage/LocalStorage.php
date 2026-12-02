<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Storage;

use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\ValueObject\BaseFileName;
use Slink\Shared\Infrastructure\Exception\NotFoundException;
use Slink\Shared\Infrastructure\Exception\Storage\LocalStorageException;
use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\DirectoryStorageInterface;
use Symfony\Component\HttpFoundation\File\File;

final class LocalStorage extends AbstractStorage implements DirectoryStorageInterface {
  
  /**
   * @param ConfigurationProviderInterface $configurationProvider
   * @return void
   */
  #[\Override]
  function init(ConfigurationProviderInterface $configurationProvider): void {
    $this->setServerRoot($configurationProvider->get('storage.adapter.local.dir'));
  }
  
  /**
   * @param File $file
   * @param string $fileName
   * @return void
   * @throws NotFoundException
   */
  public function upload(File $file, string $fileName): void {
    $path = $this->getPath();
    
    if (!$path) {
      throw new NotFoundException();
    }
    
    $this->mkdir($path);

    $file->move($path, $fileName);
  }
  
  public function write(string $path, string $content): void {
    file_put_contents($path, $content);
  }
  
  /**
   * @throws NotFoundException
   */
  public function read(string $path): ?string {
    if (!is_file($path)) {
      return null;
    }

    try {
      $content = file_get_contents($path);
      return $content === false ? null : $content;
    } catch (\Exception $e) {
      throw new NotFoundException();
    }
  }
  
  /**
   * @param string $fileName
   * @return FileStream
   * @throws NotFoundException
   */
  public function readStream(string $fileName): FileStream {
    $path = $this->getPath($fileName);

    if (!$path || !is_file($path)) {
      throw new NotFoundException();
    }

    $resource = fopen($path, 'rb');

    if ($resource === false) {
      throw new NotFoundException();
    }

    return new FileStream($resource);
  }

  /**
   * @throws NotFoundException
   */
  public function fileSize(string $fileName): int {
    $path = $this->getPath($fileName);

    if (!$path || !is_file($path)) {
      throw new NotFoundException();
    }

    clearstatcache(true, $path);
    $size = filesize($path);

    if ($size === false) {
      throw new NotFoundException();
    }

    return $size;
  }

  #[\Override]
  public function readSource(string $fileName): FileSource {
    $path = $this->getPath($fileName);

    if (!$path || !is_file($path)) {
      throw new NotFoundException();
    }

    return FileSource::fromLocalPath($path);
  }

  public function delete(string $fileName): void {
    $imagePath = $this->getPath() . '/' . $fileName;
    
    if (file_exists($imagePath)) {
      unlink($imagePath);
    }
    
    $name = BaseFileName::fromFileName($fileName)->toString();
    $this->deleteCacheFiles($name);
  }

  protected function deletePath(string $path): void {
    if (file_exists($path)) {
      unlink($path);
    }
  }

  private function deleteCacheFiles(string $prefix): void {
    $cachePath = $this->getPath(isCache: true);
    
    if (!$cachePath || !is_dir($cachePath)) {
      return;
    }
    
    $files = glob($cachePath . '/' . $prefix . '-*');
    
    if ($files === false) {
      return;
    }
    
    foreach ($files as $file) {
      if (is_file($file)) {
        unlink($file);
      }
    }
  }
  
  public function exists(string $path): bool {
    return file_exists($path);
  }
  
  public function mkdir(string $path): void {
    if (!is_dir($path) && !@mkdir($path, 0755, true) && !is_dir($path)) {
      throw LocalStorageException::unableToCreateDirectory($path);
    }
  }
  
  /**
   * @return int
   */
  public function clearCache(): int {
    $cachePath = $this->getPath(isCache: true);
    
    if (!$cachePath || !is_dir($cachePath)) {
      return 0;
    }
    
    $count = 0;
    $files = glob($cachePath . '/*');
    
    if ($files === false) {
      return 0;
    }
    
    foreach ($files as $file) {
      if (is_file($file)) {
        unlink($file);
        $count++;
      }
    }
    
    return $count;
  }
  
  /**
   * @return string
   */
  public static function getAlias(): string {
    return StorageProvider::Local->value;
  }
}