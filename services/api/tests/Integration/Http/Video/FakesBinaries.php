<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use Symfony\Component\Filesystem\Filesystem;

trait FakesBinaries {
  private function binaryFolder(): string {
    $folder = \sys_get_temp_dir() . '/slink_binaries_' . \bin2hex(\random_bytes(8));
    \mkdir($folder);

    return $folder;
  }

  private function fakeBinary(string $folder, string $name, string $script): void {
    \file_put_contents($folder . '/' . $name, $script);
    \chmod($folder . '/' . $name, 0755);
  }

  private function usePath(string $path): void {
    \putenv('PATH=' . $path);
    $_ENV['PATH'] = $path;
    $_SERVER['PATH'] = $path;
  }

  private function removeFolder(string $folder): void {
    new Filesystem()->remove($folder);
  }
}
