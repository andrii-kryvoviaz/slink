<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem\Storage;

use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Infrastructure\Exception\NotFoundException;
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
   * @param string $fileName
   * @return int
   * @throws NotFoundException
   */
  public function fileSize(string $fileName): int;

  /**
   * @param list<string> $fileNames
   * @return array<string, int>
   */
  public function fileSizes(array $fileNames): array;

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
