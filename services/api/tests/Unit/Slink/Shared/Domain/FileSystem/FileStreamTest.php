<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Domain\FileSystem;

use Aws\HashingStream;
use Aws\PhpHash;
use GuzzleHttp\Psr7\StreamWrapper;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\FileSystem\FileStream;

final class FileStreamTest extends TestCase {
  private const int LENGTH = 100_000;

  /**
   * @return iterable<string, array{int, int}>
   */
  public static function slices(): iterable {
    yield 'whole body' => [0, self::LENGTH];
    yield 'head' => [0, 100];
    yield 'middle' => [40_000, 20_000];
    yield 'tail' => [99_900, 100];
    yield 'length beyond the end' => [99_990, 500];
    yield 'offset beyond the end' => [self::LENGTH + 10, 5];
    yield 'nothing' => [10, 0];
  }

  #[Test]
  #[DataProvider('slices')]
  public function itCopiesASliceOfASeekableStream(int $offset, int $length): void {
    $content = self::content();
    $expected = \substr($content, $offset, $length);

    [$copied, $output] = self::copy(FileStream::fromString($content), $offset, $length);

    self::assertSame(\strlen($expected), $copied);
    self::assertSame($expected, $output);
  }

  #[Test]
  #[DataProvider('slices')]
  public function itCopiesASliceOfAStreamThatCannotSeek(int $offset, int $length): void {
    $content = self::content();
    $expected = \substr($content, $offset, $length);

    [$copied, $output] = self::copy($this->pipe($content), $offset, $length);

    self::assertSame(\strlen($expected), $copied);
    self::assertSame($expected, $output);
  }

  #[Test]
  #[DataProvider('slices')]
  public function itCopiesASliceOfAStreamThatIgnoresSeeking(int $offset, int $length): void {
    $content = self::content();
    $expected = \substr($content, $offset, $length);
    $resource = StreamWrapper::getResource(new HashingStream(Utils::streamFor($content), new PhpHash('sha256')));

    [$copied, $output] = self::copy(new FileStream($resource, \strlen($content)), $offset, $length);

    self::assertSame(\strlen($expected), $copied);
    self::assertSame($expected, $output);
  }

  #[Test]
  public function itCopiesConsecutiveSlicesOfAStreamThatCannotSeek(): void {
    $content = self::content();
    $stream = $this->pipe($content);

    self::assertSame(\substr($content, 500, 1000), self::copy($stream, 500, 1000)[1]);
    self::assertSame(\substr($content, 1500, 1000), self::copy($stream, 1500, 1000)[1]);
    self::assertSame(\substr($content, 9000, 1000), self::copy($stream, 9000, 1000)[1]);
  }

  #[Test]
  public function itCopiesAnEarlierSliceOfASeekableStream(): void {
    $content = self::content();
    $stream = FileStream::fromString($content);

    self::copy($stream, 50_000, 10);

    self::assertSame(\substr($content, 5, 10), self::copy($stream, 5, 10)[1]);
  }

  #[Test]
  public function itRefusesToCopyAnEarlierSliceOfAStreamThatCannotSeek(): void {
    $stream = $this->pipe(self::content());
    self::copy($stream, 500, 10);

    $this->expectException(\RuntimeException::class);

    self::copy($stream, 5, 10);
  }

  #[Test]
  public function itKnowsTheSizeOfAString(): void {
    self::assertSame(self::LENGTH, FileStream::fromString(self::content())->size());
    self::assertSame(0, FileStream::fromString('')->size());
  }

  #[Test]
  public function itClosesItsResourceOnce(): void {
    $stream = FileStream::fromString('content');
    $resource = $stream->resource();

    $stream->close();
    $stream->close();

    self::assertFalse(\is_resource($resource));
  }

  private static function content(): string {
    return \substr(\str_repeat(\implode('', \range('a', 'z')) . "\0\n7", 4000), 0, self::LENGTH);
  }

  /**
   * @return array{int, string}
   */
  private static function copy(FileStream $stream, int $offset, int $length): array {
    $output = \fopen('php://memory', 'w+b');
    self::assertIsResource($output);

    $copied = $stream->copyTo($output, $offset, $length);

    return [$copied, (string) \stream_get_contents($output, offset: 0)];
  }

  private function pipe(string $content): FileStream {
    $path = (string) \tempnam(\sys_get_temp_dir(), 'slink_pipe_');
    \file_put_contents($path, $content);
    $pipe = \popen('cat ' . \escapeshellarg($path) . ' 2>/dev/null', 'r');
    self::assertIsResource($pipe);
    self::assertFalse(\stream_get_meta_data($pipe)['seekable']);

    return new FileStream($pipe, \strlen($content));
  }
}
