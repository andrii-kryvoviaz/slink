<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\Kind;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Domain\ValueObject\Video;
use Slink\Shared\Domain\ValueObject\ID;

final class MediaPosterTest extends TestCase {
  #[Test]
  #[TestWith([Poster::Pending, Poster::Ready])]
  #[TestWith([Poster::Pending, Poster::None])]
  #[TestWith([Poster::None, Poster::Ready])]
  public function aVideoWithoutAReadyPosterChangesIt(Poster $current, Poster $next): void {
    $media = $this->media('video/mp4', new Video(new Dimensions(640, 360), 1.5, $current));

    $media->updatePoster($next);

    self::assertEquals(new Video(new Dimensions(640, 360), 1.5, $next), $media->getMetadata()->getKind());
  }

  #[Test]
  #[TestWith([Poster::None])]
  #[TestWith([Poster::Pending])]
  #[TestWith([Poster::Ready])]
  public function aReadyPosterIsNeverOverwritten(Poster $next): void {
    $this->assertRefused($this->media('video/mp4', new Video(new Dimensions(640, 360), 1.5, Poster::Ready)), $next);
  }

  #[Test]
  public function anImageHasNoPosterToChange(): void {
    $this->assertRefused($this->media('image/png', new Image(new Dimensions(8, 6))), Poster::Ready);
  }

  private function assertRefused(Media $media, Poster $next): void {
    $media->releaseEvents();

    try {
      $media->updatePoster($next);
      self::fail('The poster was changed.');
    } catch (\LogicException) {
      self::assertSame([], $media->releaseEvents());
    }
  }

  private function media(string $mimeType, Kind $kind): Media {
    return Media::create(
      ID::generate(),
      null,
      MediaAttributes::create('clip.mp4', ''),
      new MediaMetadata(512, $mimeType, $kind, 'hash'),
    );
  }
}
