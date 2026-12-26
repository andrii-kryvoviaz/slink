<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

#[Group('sc-1216')]
final class ImageResourceTest extends TestCase {
  #[Test]
  public function theResourceOfANewImageIsCreatedWhenItsAttributesSay(): void {
    $createdAt = DateTime::fromString('2021-02-03 04:05:06');

    $image = Media::create(
      ID::generate(),
      ID::generate(),
      MediaAttributes::create('new.png', 'New', true, $createdAt),
      new MediaMetadata(1024, 'image/png', new Image(2, 2)),
    );

    self::assertEquals($createdAt, $image->resource()->createdAt());
  }
}
