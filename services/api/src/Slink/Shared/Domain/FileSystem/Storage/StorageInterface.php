<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem\Storage;

use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\FileStream;
use Symfony\Component\HttpFoundation\File\File;

interface StorageInterface {
  /**
   * @param File $file
   * @param string $fileName
   * @return void
   */
  public function upload(File $file, string $fileName): void;

  /**
   * @param string $fileName
   * @return string|null
   */
  public function readImage(string $fileName): ?string;

  /**
   * @param string $fileName
   * @return void
   */
  public function delete(string $fileName): void;

  /**
   * @param string $path
   * @return bool
   */
  public function exists(string $path): bool;

  /**
   * @param string $path
   * @param string $content
   * @return void
   */
  public function write(string $path, string $content): void;

  /**
   * @param string $path
   * @return string|null
   */
  public function read(string $path): ?string;

  /**
   * @param string $fileName
   * @return FileStream
   */
  public function readStream(string $fileName): FileStream;

  /**
   * Size in bytes of a stored file; throws NotFoundException, like readStream, when it is missing.
   *
   * @param string $fileName
   * @return int
   */
  public function fileSize(string $fileName): int;

  /**
   * @param string $fileName
   * @return FileSource
   */
  public function readSource(string $fileName): FileSource;

  /**
   * @param string $fileName
   * @return string
   */
  public function cachePath(string $fileName): string;

  /**
   * @return string
   */
  public static function getAlias(): string;
}
