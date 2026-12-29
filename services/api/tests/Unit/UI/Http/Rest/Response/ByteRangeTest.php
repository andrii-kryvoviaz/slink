<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Response;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use UI\Http\Rest\Response\ByteRange;

final class ByteRangeTest extends TestCase {
  /**
   * @return iterable<string, array{string, int, int, string}>
   */
  public static function satisfiable(): iterable {
    yield 'first and last byte' => ['bytes=0-99', 0, 100, 'bytes 0-99/1000'];
    yield 'single byte' => ['bytes=5-5', 5, 1, 'bytes 5-5/1000'];
    yield 'open end' => ['bytes=100-', 100, 900, 'bytes 100-999/1000'];
    yield 'open end from the first byte' => ['bytes=0-', 0, 1000, 'bytes 0-999/1000'];
    yield 'suffix' => ['bytes=-100', 900, 100, 'bytes 900-999/1000'];
    yield 'suffix longer than the file' => ['bytes=-5000', 0, 1000, 'bytes 0-999/1000'];
    yield 'last byte beyond the end' => ['bytes=990-5000', 990, 10, 'bytes 990-999/1000'];
    yield 'last byte beyond the integer range' => ['bytes=990-99999999999999999999', 990, 10, 'bytes 990-999/1000'];
    yield 'unit in capitals' => ['Bytes=0-99', 0, 100, 'bytes 0-99/1000'];
  }

  /**
   * @return iterable<string, array{?string}>
   */
  public static function ignored(): iterable {
    yield 'no header' => [null];
    yield 'empty header' => [''];
    yield 'no positions' => ['bytes=-'];
    yield 'letters' => ['bytes=abc'];
    yield 'negative first byte' => ['bytes=-1-5'];
    yield 'other unit' => ['items=0-5'];
    yield 'several ranges' => ['bytes=0-9,20-29'];
    yield 'last byte before the first' => ['bytes=50-10'];
  }

  /**
   * @return iterable<string, array{string, int}>
   */
  public static function unsatisfiable(): iterable {
    yield 'start at the size' => ['bytes=1000-', 1000];
    yield 'start beyond the size' => ['bytes=5000-6000', 1000];
    yield 'start beyond the integer range' => ['bytes=99999999999999999999-', 1000];
    yield 'zero suffix' => ['bytes=-0', 1000];
    yield 'start in an empty file' => ['bytes=0-', 0];
    yield 'suffix of an empty file' => ['bytes=-5', 0];
  }

  #[Test]
  #[DataProvider('satisfiable')]
  public function itResolvesASatisfiableRange(string $header, int $start, int $length, string $contentRange): void {
    $range = ByteRange::fromHeader($header, 1000);

    self::assertNotNull($range);
    self::assertTrue($range->partial);
    self::assertSame($start, $range->start);
    self::assertSame($length, $range->length);
    self::assertSame($contentRange, $range->contentRange());
  }

  #[Test]
  #[DataProvider('ignored')]
  public function itFallsBackToTheFullBody(?string $header): void {
    $range = ByteRange::fromHeader($header, 1000);

    self::assertNotNull($range);
    self::assertFalse($range->partial);
    self::assertSame(0, $range->start);
    self::assertSame(1000, $range->length);
  }

  #[Test]
  #[DataProvider('unsatisfiable')]
  public function itReportsAnUnsatisfiableRange(string $header, int $size): void {
    self::assertNull(ByteRange::fromHeader($header, $size));
  }
}
