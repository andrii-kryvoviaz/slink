<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Infrastructure\Service;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Infrastructure\Service\MediaResourceAdapter;
use Slink\Resource\Domain\ValueObject\Card;
use Slink\Shared\Domain\DataStructures\HashMap;
use Slink\Shared\Domain\ValueObject\ID;

#[Group('sc-1216')]
final class MediaResourceAdapterTest extends TestCase {
  #[Test]
  public function theCardOfAnImageLinksToItsPage(): void {
    $id = ID::generate()->toString();
    $image = Media::create(
      ID::fromString($id),
      null,
      MediaAttributes::create('stored.png', 'Stored'),
      new MediaMetadata(1024, 'image/png', new Image(new Dimensions(8, 6))),
    );
    $media = $this->createStub(MediaStoreRepositoryInterface::class);
    $media->method('getByIds')->willReturn(new HashMap([$id => $image]));

    self::assertEquals([
      $id => new Card('stored.png', '/media/stored.png', '/info/' . $id, 'stored.png', 'png', 8, 6),
    ], new MediaResourceAdapter($media)->resolve([$id]));
  }
}
