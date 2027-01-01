<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaMetadata;

final class MediaMetadataTest extends TestCase {
  #[Test]
  public function itComparesEveryFieldIncludingTheHash(): void {
    $metadata = new MediaMetadata(1024, 'image/png', new Image(new Dimensions(64, 48)), 'first');

    self::assertTrue($metadata->equals(new MediaMetadata(1024, 'image/png', new Image(new Dimensions(64, 48)), 'first')));
    self::assertFalse($metadata->equals(new MediaMetadata(1024, 'image/png', new Image(new Dimensions(64, 48)), 'second')));
    self::assertFalse($metadata->equals(new MediaMetadata(1024, 'image/png', new Image(new Dimensions(65, 48)), 'first')));
  }
}
