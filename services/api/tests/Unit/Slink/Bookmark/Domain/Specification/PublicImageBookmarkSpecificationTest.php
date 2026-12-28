<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Bookmark\Domain\Specification;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Bookmark\Domain\Exception\PrivateImageBookmarkException;
use Slink\Bookmark\Domain\Specification\PublicImageBookmarkSpecification;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\VisibilitySeams;

#[Group('sc-1711')]
final class PublicImageBookmarkSpecificationTest extends TestCase {
  use VisibilitySeams;

  private function specification(bool $isPublic): PublicImageBookmarkSpecification {
    return new PublicImageBookmarkSpecification($this->visibilityAnswering($isPublic));
  }

  #[Test]
  public function itThrowsExceptionWhenImageIsNotPublic(): void {
    $specification = $this->specification(false);

    $this->expectException(PrivateImageBookmarkException::class);
    $this->expectExceptionMessage('Cannot bookmark a private image');

    $specification->ensureResourceIsPublic(ID::generate());
  }

  #[Test]
  public function itPassesWhenImageIsPublic(): void {
    $specification = $this->specification(true);

    $this->expectNotToPerformAssertions();

    $specification->ensureResourceIsPublic(ID::generate());
  }
}
