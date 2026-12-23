<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem;

use Slink\Shared\Domain\ValueObject\AbstractStringValueObject;

final readonly class Checksum extends AbstractStringValueObject {
  public static function ofFile(string $path): self {
    $value = @sha1_file($path);

    if ($value === false) {
      throw new \RuntimeException(sprintf('Could not read %s to calculate its checksum', basename($path)));
    }

    return new self($value);
  }

  public static function ofContent(string $content): self {
    return new self(sha1($content));
  }
}
