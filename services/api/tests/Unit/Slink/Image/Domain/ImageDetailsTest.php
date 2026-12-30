<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\ValueObject\ID;

#[Group('sc-1228')]
final class ImageDetailsTest extends TestCase {
  #[Test]
  public function anImageStandsForItselfWithItsOwnFile(): void {
    self::assertSame('harbour.gif', $this->image()->previewFile());
  }

  private function image(): Media {
    return Media::create(
      ID::generate(),
      ID::generate(),
      MediaAttributes::create('harbour.gif', ''),
      new MediaMetadata(1024, 'image/gif', new Image(new Dimensions(8, 6))),
    );
  }
}
