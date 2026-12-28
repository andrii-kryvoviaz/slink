<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\Exception\InvalidValueObjectException;
use Slink\Shared\Domain\ValueObject\Size;

final class SizeTest extends TestCase {
  #[Test]
  #[TestWith(['0', 0, '0M'])]
  #[TestWith(['1', 1, '1k'])]
  #[TestWith(['1025', 1025, '2k'])]
  #[TestWith(['20971520', 20971520, '20M'])]
  #[TestWith(['500k', 512000, '500k'])]
  #[TestWith(['1024K', 1048576, '1M'])]
  #[TestWith(['1ki', 1024, '1k'])]
  #[TestWith(['15M', 15728640, '15M'])]
  #[TestWith(['20m', 20971520, '20M'])]
  #[TestWith(['20Mi', 20971520, '20M'])]
  #[TestWith(['1G', 1073741824, '1024M'])]
  #[TestWith(['2gi', 2147483648, '2048M'])]
  public function itKnowsItsBytesAndWritesItselfLikeTheSettings(string $value, int $bytes, string $text): void {
    $size = Size::parse($value);

    $this->assertSame($bytes, $size->bytes);
    $this->assertSame($text, $size->toString());
  }

  #[Test]
  #[TestWith([''])]
  #[TestWith(['M'])]
  #[TestWith(['-1M'])]
  #[TestWith(['1.5M'])]
  #[TestWith(['5 M'])]
  #[TestWith(['5MB'])]
  #[TestWith(['5T'])]
  #[TestWith(['5i'])]
  public function itRefusesWhatIsNoSize(string $value): void {
    $this->expectException(InvalidValueObjectException::class);

    Size::parse($value);
  }

  #[Test]
  public function itIsExceededByOneByteMore(): void {
    $size = Size::parse('1k');

    $this->assertFalse($size->isExceededBy(1024));
    $this->assertTrue($size->isExceededBy(1025));
  }
}
