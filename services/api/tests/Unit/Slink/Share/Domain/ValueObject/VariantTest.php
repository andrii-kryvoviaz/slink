<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Share\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Domain\Exception\InvalidArgumentException;

final class VariantTest extends TestCase {
  #[Test]
  #[TestWith(['a/b'])]
  #[TestWith(['../png'])]
  #[TestWith(['jpg?width=300&filter=cool'])]
  #[TestWith(['webp.jpg'])]
  #[TestWith(["png\n"])]
  public function aVariantNoAddressCanNameIsRefusedByItsField(string $extension): void {
    try {
      new Variant($extension);
      self::fail('The variant was accepted.');
    } catch (InvalidArgumentException $exception) {
      self::assertSame('format', $exception->getProperty());
    }
  }

  #[Test]
  public function aSizeOfZeroTransformsNothing(): void {
    self::assertFalse(new Variant(parameters: ['width' => 0])->transforms());
    self::assertTrue(new Variant(parameters: ['width' => 0, 'filter' => 'noir'])->transforms());
  }

  #[Test]
  #[TestWith([null, false])]
  #[TestWith(['', false])]
  #[TestWith(['original', false])]
  #[TestWith(['webp', true])]
  public function onlyAnotherExtensionConverts(?string $extension, bool $converts): void {
    self::assertSame($converts, new Variant($extension)->converts());
  }
}
