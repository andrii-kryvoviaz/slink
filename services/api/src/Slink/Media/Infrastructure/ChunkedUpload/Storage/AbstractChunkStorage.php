<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\ChunkedUpload\Storage;

use Slink\Shared\Domain\FileSystem\Storage\Area;
use Symfony\Component\HttpFoundation\File\File;

abstract class AbstractChunkStorage implements ChunkStorageInterface {
  protected const string COMPLETION_MARKER = '.complete';

  protected function prefix(string $uploadId): string {
    return \implode('/', [$this->chunksRoot(), $uploadId]);
  }

  protected function chunksRoot(): string {
    return Area::Chunks->path();
  }

  /**
   * @param array<int> $indices
   */
  public function assemble(string $uploadId, array $indices): File {
    $temp = \tempnam(\sys_get_temp_dir(), 'slink_chunked_');
    if ($temp === false) {
      throw new \RuntimeException('Unable to create temporary file for chunk assembly.');
    }

    $handle = \fopen($temp, 'wb');
    if ($handle === false) {
      @\unlink($temp);

      throw new \RuntimeException('Unable to open target file for chunk assembly.');
    }

    try {
      foreach ($indices as $index) {
        $chunk = $this->readChunk($uploadId, $index);

        if ($chunk === null) {
          throw new \RuntimeException(\sprintf('Missing chunk %d during assembly.', $index));
        }

        \fwrite($handle, $chunk);
      }
    } catch (\Throwable $exception) {
      \fclose($handle);
      @\unlink($temp);

      throw $exception;
    }

    \fclose($handle);

    return new File($temp);
  }
}
