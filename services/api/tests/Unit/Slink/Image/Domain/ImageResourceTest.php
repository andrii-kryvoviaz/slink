<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Image;
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Image\Domain\ValueObject\ImageMetadata;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

#[Group('sc-1216')]
final class ImageResourceTest extends TestCase {
  #[Test]
  public function theResourceOfANewImageIsCreatedWhenItsAttributesSay(): void {
    $createdAt = DateTime::fromString('2021-02-03 04:05:06');

    $image = Image::create(
      ID::generate(),
      ID::generate(),
      ImageAttributes::create('new.png', 'New', true, $createdAt),
      new ImageMetadata(1024, 'image/png', 2, 2),
    );

    self::assertEquals($createdAt, $image->resource()->createdAt());
  }
}
