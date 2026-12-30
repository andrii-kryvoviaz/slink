<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Event\MediaWasCreated;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\ValueObject\ID;

#[Group('sc-1216')]
final class ImageResourceTest extends TestCase {
  #[Test]
  public function theResourceOfANewImageIsCreatedWhenItsEventSays(): void {
    $image = Media::create(
      ID::generate(),
      ID::generate(),
      MediaAttributes::create('new.png', 'New'),
      new MediaMetadata(1024, 'image/png', new Image(new Dimensions(2, 2))),
    );

    [$event] = $image->releaseEvents();

    self::assertInstanceOf(MediaWasCreated::class, $event);
    self::assertEquals($event->createdAt, $image->resource()->createdAt());
  }
}
