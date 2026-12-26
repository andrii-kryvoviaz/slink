<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Bookmark\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Bookmark\Domain\ValueObject\BookmarkStatus;

final class BookmarkStatusTest extends TestCase {
  #[Test]
  public function itConvertsToPayload(): void {
    $status = new BookmarkStatus(true, 42);

    $payload = $status->toPayload();

    $this->assertArrayHasKey('isBookmarked', $payload);
    $this->assertArrayHasKey('bookmarkCount', $payload);
    $this->assertTrue($payload['isBookmarked']);
    $this->assertEquals(42, $payload['bookmarkCount']);
  }
}
