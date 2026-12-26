<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Collection\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Domain\ValueObject\CollectionDescription;

final class CollectionDescriptionTest extends TestCase {
  #[Test]
  public function itAllowsEmptyDescription(): void {
    $description = CollectionDescription::fromString('');
    
    $this->assertEquals('', $description->toString());
  }

  #[Test]
  #[TestWith(['  My description  ', 'My description'], 'surrounding spaces')]
  #[TestWith(["Line 1\nLine 2\nLine 3", "Line 1\nLine 2\nLine 3"], 'inner newlines kept')]
  public function itTrimsWhitespace(string $value, string $expected): void {
    $description = CollectionDescription::fromString($value);
    
    $this->assertEquals($expected, $description->toString());
  }

  #[Test]
  public function itAllowsMaximumLength(): void {
    $longDescription = str_repeat('a', 500);
    $description = CollectionDescription::fromString($longDescription);
    
    $this->assertEquals($longDescription, $description->toString());
  }
}
