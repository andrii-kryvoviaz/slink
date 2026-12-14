<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Collection\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Domain\ValueObject\CollectionArchive;

final class CollectionArchiveTest extends TestCase {
  #[Test]
  public function itNumbersEntriesUsingTheWidthOfTheFinalCount(): void {
    $archive = new CollectionArchive('Test', array_fill(0, 10, ['fileName' => 'image.jpg', 'size' => 14]));
    $entries = $archive->getEntries();

    self::assertSame('01-image.jpg', $entries[0]->getFile()->name());
    self::assertSame('10-image.jpg', $entries[9]->getFile()->name());
  }
}
