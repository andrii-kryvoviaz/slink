<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Exception\Storage;

final class LocalStorageException extends \RuntimeException {
  public static function unableToCreateDirectory(string $path): self {
    return new self(\sprintf('Unable to create directory "%s".', $path));
  }

  public static function unableToRename(string $from, string $to): self {
    return new self(\sprintf(
      'Unable to rename the folder "%1$s" to "%2$s". If it is mounted, change the mount to "%2$s"; otherwise rename it yourself or check the folder permissions, then start Slink again.',
      $from,
      $to,
    ));
  }
}
