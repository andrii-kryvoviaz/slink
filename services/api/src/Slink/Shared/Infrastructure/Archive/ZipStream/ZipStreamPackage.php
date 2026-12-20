<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Archive\ZipStream;

use Slink\Shared\Domain\Archive\ArchiveFile;
use Slink\Shared\Domain\Archive\ArchivePackageInterface;
use ZipStream\ZipStream;

final readonly class ZipStreamPackage implements ArchivePackageInterface {
  public function __construct(private ZipStream $zip) {
  }

  public function add(ArchiveFile $file, mixed $stream): void {
    $this->zip->addFileFromStream(
      fileName: $file->name(),
      stream: $stream,
      exactSize: $file->size(),
    );
  }

  public function finish(): void {
    $this->zip->finish();
  }
}
