<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Event\MediaTagsWereReassigned;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\ValueObject\ID;

final class MediaTagsTest extends TestCase {
  private function media(ID ...$tagIds): Media {
    $media = Media::create(
      ID::generate(),
      ID::generate(),
      MediaAttributes::create('photo.png', 'a photo'),
      new MediaMetadata(512, 'image/png', new Image(new Dimensions(800, 600)), 'hash'),
    );
    $media->changeTags([], array_values($tagIds));
    $media->releaseEvents();

    return $media;
  }

  #[Test]
  public function aChangeRemovesThenAddsAndKeepsEveryOtherTag(): void {
    [$kept, $removed, $both, $added] = [ID::generate(), ID::generate(), ID::generate(), ID::generate()];
    $media = $this->media($kept, $removed, $both);

    $media->changeTags([$removed, $both, ID::generate()], [$added, $both]);

    self::assertEqualsCanonicalizing(
      [$kept->toString(), $both->toString(), $added->toString()],
      $media->getTagIds(),
    );
    $events = $media->releaseEvents();
    self::assertCount(1, $events);
    self::assertInstanceOf(MediaTagsWereReassigned::class, $events[0]);
    self::assertSame($media->getTagIds(), $events[0]->tags->toArray());
  }

  #[Test]
  public function aChangeThatLeavesTheSameTagsRecordsNothing(): void {
    $held = ID::generate();
    $media = $this->media($held);

    $media->changeTags([ID::generate(), $held], [$held]);

    self::assertSame([$held->toString()], $media->getTagIds());
    self::assertSame([], $media->releaseEvents());
  }
}
