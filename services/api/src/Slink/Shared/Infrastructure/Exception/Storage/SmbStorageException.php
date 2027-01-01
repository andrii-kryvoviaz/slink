<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Exception\Storage;

final class SmbStorageException extends \RuntimeException {
  public static function unableToRename(string $from, string $to, \Throwable $previous): self {
    return new self(\sprintf(
      'Unable to rename the folder "%s" to "%s" on the SMB share. Check that the share is reachable and that the SMB user may rename folders, or rename it yourself, then start Slink again.',
      $from,
      $to,
    ), previous: $previous);
  }
}
