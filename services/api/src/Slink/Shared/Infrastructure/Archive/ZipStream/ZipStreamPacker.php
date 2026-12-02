<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Archive\ZipStream;

use LogicException;
use RuntimeException;
use Slink\Shared\Domain\Archive\ArchiveFormat;
use Slink\Shared\Domain\Archive\ArchivePackageInterface;
use Slink\Shared\Domain\Archive\ArchivePackerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use ZipStream\CompressionMethod;
use ZipStream\OperationMode;
use ZipStream\ZipStream;

#[AsAlias(ArchivePackerInterface::class)]
final readonly class ZipStreamPacker implements ArchivePackerInterface {
  public function format(): ArchiveFormat {
    return ArchiveFormat::Zip;
  }

  public function size(array $files): int {
    $sink = fopen('php://memory', 'wb');
    if ($sink === false) {
      throw new RuntimeException('Unable to open the archive simulation stream');
    }

    try {
      $zip = $this->zip(OperationMode::SIMULATE_STRICT, $sink);

      foreach ($files as $file) {
        $zip->addFileFromCallback(
          fileName: $file->name(),
          callback: static fn () => throw new LogicException('A strict simulation never reads file contents'),
          exactSize: $file->size(),
        );
      }

      return $zip->finish();
    } finally {
      fclose($sink);
    }
  }

  public function open(mixed $outputStream): ArchivePackageInterface {
    return new ZipStreamPackage($this->zip(OperationMode::NORMAL, $outputStream));
  }

  /** @param resource $outputStream */
  private function zip(OperationMode $mode, mixed $outputStream): ZipStream {
    return new ZipStream(
      operationMode: $mode,
      outputStream: $outputStream,
      defaultCompressionMethod: CompressionMethod::STORE,
      sendHttpHeaders: false,
      flushOutput: $mode === OperationMode::NORMAL,
    );
  }
}
