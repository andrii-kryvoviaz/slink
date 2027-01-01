<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service;

use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Filesystem\Filesystem;

final readonly class Workspace {
  public const string PREFIX = 'slink_upload_';

  /**
   * @template T
   * @param callable(string): T $work
   * @return T
   */
  public static function within(callable $work): mixed {
    $path = \sprintf('%s/%s%s', \sys_get_temp_dir(), self::PREFIX, ID::generate());
    $filesystem = new Filesystem();

    try {
      $filesystem->mkdir($path, 0700);

      return $work($path);
    } finally {
      $filesystem->remove($path);
    }
  }
}
