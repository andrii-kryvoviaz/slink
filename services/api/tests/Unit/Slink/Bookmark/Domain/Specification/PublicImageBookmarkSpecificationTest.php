<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Bookmark\Domain\Specification;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Bookmark\Domain\Exception\PrivateImageBookmarkException;
use Slink\Bookmark\Domain\Specification\PublicImageBookmarkSpecification;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\AccessSeams;
use Tests\Support\VisibilitySeams;

#[Group('sc-1711')]
final class PublicImageBookmarkSpecificationTest extends TestCase {
  use AccessSeams;
  use VisibilitySeams;

  private function specification(bool $isPublic): PublicImageBookmarkSpecification {
    $image = $this->createStub(ImageView::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));
    $image->method('getAttributes')->willReturn(ImageAttributes::create('photo.png', 'a photo', !$isPublic));

    $repository = $this->createStub(ImageRepositoryInterface::class);
    $repository->method('oneById')->willReturn($image);

    return self::assembled(
      PublicImageBookmarkSpecification::class,
      $repository,
      $this->visibilityAnswering($isPublic),
    );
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
