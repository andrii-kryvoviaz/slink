<?php

declare(strict_types=1);

namespace Unit\Slink\Media\Infrastructure\ChunkedUpload;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Infrastructure\ChunkedUpload\Exception\ChunkIndexOutOfRangeException;
use Slink\Media\Infrastructure\ChunkedUpload\Exception\ChunkTooLargeException;
use Slink\Media\Infrastructure\ChunkedUpload\UploadToken;

final class UploadTokenTest extends TestCase {
  #[Test]
  #[TestWith([1, 1])]
  #[TestWith([1024, 1])]
  #[TestWith([1025, 2])]
  #[TestWith([0, 1])]
  public function itCountsTheChunksOfAnUpload(int $totalSize, int $expected): void {
    self::assertSame($expected, $this->token($totalSize)->getTotalChunks());
  }

  #[Test]
  public function itAdmitsAFullLastChunk(): void {
    $this->expectNotToPerformAssertions();

    $this->token(2048)->admit(1, 1024);
  }

  /**
   * @param class-string<\Throwable> $exception
   */
  #[Test]
  #[TestWith([-1, 1024, ChunkIndexOutOfRangeException::class])]
  #[TestWith([2, 1024, ChunkIndexOutOfRangeException::class])]
  #[TestWith([0, 1025, ChunkTooLargeException::class])]
  public function itRefusesAChunkOutsideTheUpload(int $index, int $bytes, string $exception): void {
    $this->expectException($exception);

    $this->token(2048)->admit($index, $bytes);
  }

  private function token(int $totalSize): UploadToken {
    return UploadToken::create(
      uploadId: 'upload-1',
      ownerId: null,
      fileName: 'sample.png',
      totalSize: $totalSize,
      mimeType: 'image/png',
      isPublic: false,
      description: '',
      tagIds: [],
      collectionIds: [],
      chunkSize: 1024,
      expiresAt: 9999999999,
    );
  }
}
