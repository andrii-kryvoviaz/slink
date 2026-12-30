<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Event\MediaWasDeleted;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\Kind;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\ValueObject\ID;

#[Group('sc-1215')]
#[Group('sc-1227')]
final class ImageTest extends TestCase {
  #[Test]
  public function itCreatesImage(): void {
    $id = ID::generate();
    $userId = ID::generate();
    $attributes = MediaAttributes::create('test.jpg', 'Test description');
    $metadata = new MediaMetadata(1024, 'image/jpeg', new Image(new Dimensions(800, 600)));

    $image = Media::create($id, $userId, $attributes, $metadata);

    $this->assertEquals($id, $image->aggregateRootId());
    $this->assertEquals($userId, $image->getUserId());
    $this->assertEquals($attributes, $image->getAttributes());
    $this->assertEquals($metadata, $image->getMetadata());
  }

  #[Test]
  public function itUpdatesAttributes(): void {
    $image = $this->createTestImage();
    $newAttributes = MediaAttributes::create('updated.jpg', 'Updated description');

    $image->updateAttributes($newAttributes);

    $this->assertEquals($newAttributes, $image->getAttributes());
  }

  #[Test]
  public function itUpdatesMetadataOfTheSameKind(): void {
    $image = $this->createTestImage();
    $metadata = new MediaMetadata(2048, 'image/png', new Image(new Dimensions(400, 300)));

    $image->updateMetadata($metadata);

    $this->assertSame($metadata, $image->getMetadata());
  }

  #[Test]
  public function itRefusesMetadataOfAnotherKind(): void {
    $image = $this->createTestImage();
    $metadata = $image->getMetadata();
    $image->releaseEvents();
    $kind = $this->createStub(Kind::class);
    $kind->method('type')->willReturn(ResourceType::Video);

    try {
      $image->updateMetadata(new MediaMetadata(2048, 'video/mp4', $kind));
      self::fail('The image became a video.');
    } catch (\LogicException $refusal) {
      $this->assertSame('Media of type "image" cannot become "video".', $refusal->getMessage());
    }

    $this->assertSame($metadata, $image->getMetadata());
    $this->assertSame([], $image->releaseEvents());
  }

  #[Test]
  public function itDeletesImage(): void {
    $image = $this->createTestImage();

    $image->delete();

    $this->assertRecordedDeletion($image, false);
  }

  #[Test]
  public function itDeletesImageWithPreserveFlag(): void {
    $image = $this->createTestImage();

    $image->delete(true);

    $this->assertRecordedDeletion($image, true);
  }

  #[Test]
  public function itChecksOwnership(): void {
    $userId = ID::generate();
    $otherUserId = ID::generate();
    $image = $this->createTestImage($userId);

    $this->assertTrue($image->isOwnedBy($userId));
    $this->assertFalse($image->isOwnedBy($otherUserId));
  }

  #[Test]
  public function isOwnedByDeniesWhenUserIdIsNull(): void {
    $image = Media::create(
      ID::generate(),
      null,
      MediaAttributes::create('test.jpg', 'Test description'),
      new MediaMetadata(1024, 'image/jpeg', new Image(new Dimensions(800, 600))),
    );

    $this->assertFalse($image->isOwnedBy(ID::generate()));
  }

  #[Test]
  #[Group('sc-1179')]
  public function itKeepsNoDeletedFlag(): void {
    $image = new \ReflectionClass(Media::class);

    $this->assertFalse($image->hasMethod('isDeleted'));
    $this->assertFalse($image->hasProperty('deleted'));
  }

  private function assertRecordedDeletion(Media $image, bool $preserveOnDisk): void {
    $events = $image->releaseEvents();
    $event = \end($events);

    $this->assertInstanceOf(MediaWasDeleted::class, $event);
    $this->assertSame($preserveOnDisk, $event->preserveOnDisk);
  }

  private function createTestImage(
    ?ID              $userId = null,
    ?MediaAttributes $attributes = null,
    ?MediaMetadata   $metadata = null
  ): Media {
    $id = ID::generate();
    $userId = $userId ?? ID::generate();
    $attributes = $attributes ?? MediaAttributes::create('test.jpg', 'Test description');
    $metadata = $metadata ?? new MediaMetadata(1024, 'image/jpeg', new Image(new Dimensions(800, 600)));

    return Media::create($id, $userId, $attributes, $metadata);
  }
}
