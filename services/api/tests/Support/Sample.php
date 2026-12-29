<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final readonly class Sample {
  private const string RECIPES = __DIR__ . '/../fixtures/videos.json';

  public static function path(string $name): string {
    $path = \sprintf('%s/slink-videos-%s/%s', \sys_get_temp_dir(), \hash_file('sha1', self::RECIPES), $name);

    if (!\is_file($path)) {
      self::make($name, $path);
    }

    return $path;
  }

  private static function make(string $name, string $path): void {
    /** @var array<string, string> $recipes */
    $recipes = \json_decode((string) \file_get_contents(self::RECIPES), true, flags: JSON_THROW_ON_ERROR);
    $filesystem = new Filesystem();
    $directory = $path . '.' . \bin2hex(\random_bytes(8));
    $filesystem->mkdir($directory);

    try {
      new Process(['sh', '-c', $recipes[$name]], $directory)->mustRun();
      $filesystem->rename($directory . '/' . $name, $path, true);
    } finally {
      $filesystem->remove($directory);
    }
  }
}
