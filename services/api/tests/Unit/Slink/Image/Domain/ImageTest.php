<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Context\ImageCreationContext;
use Slink\Image\Domain\Event\ImageWasDeleted;
use Slink\Image\Domain\Exception\DuplicateImageException;
use Slink\Image\Domain\Image;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\Specification\ImageDuplicateSpecification;
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Image\Domain\ValueObject\ImageMetadata;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\MemoryProvider;

#[Group('sc-1215')]
#[Group('sc-1227')]
final class ImageTest extends TestCase {
  #[Test]
  public function itCreatesImage(): void {
    $id = ID::generate();
    $userId = ID::generate();
    $attributes = ImageAttributes::create('test.jpg', 'Test description', true);
    $metadata = new ImageMetadata(1024, 'image/jpeg', 800, 600);

    $image = Image::create($id, $userId, $attributes, $metadata);

    $this->assertEquals($id, $image->aggregateRootId());
    $this->assertEquals($userId, $image->getUserId());
    $this->assertEquals($attributes, $image->getAttributes());
    $this->assertEquals($metadata, $image->getMetadata());
  }

  #[Test]
  public function itUpdatesAttributes(): void {
    $image = $this->createTestImage();
    $newAttributes = ImageAttributes::create('updated.jpg', 'Updated description', false);

    $image->updateAttributes($newAttributes);

    $this->assertEquals($newAttributes, $image->getAttributes());
  }

  #[Test]
  public function itDeletesImage(): void {
    $userId = ID::generate();
    $image = $this->createTestImage($userId);

    $image->delete($userId);

    $this->assertRecordedDeletion($image, false);
  }

  #[Test]
  public function itDeletesImageWithPreserveFlag(): void {
    $userId = ID::generate();
    $image = $this->createTestImage($userId);

    $image->delete($userId, true);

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
  public function itThrowsExceptionWhenUploadingDuplicateImageForSameUser(): void {
    $userId = ID::generate();
    $sha1Hash = 'duplicate_hash';

    $existingImage = $this->createMockImageView($userId, $sha1Hash);

    $repository = $this->createMock(ImageRepositoryInterface::class);
    $repository->expects($this->once())
      ->method('findBySha1Hash')
      ->with($sha1Hash, $userId)
      ->willReturn($existingImage);

    $configurationProvider = new MemoryProvider(['media.enableDeduplication' => true]);

    $duplicateSpecification = new ImageDuplicateSpecification($repository, $configurationProvider);
    $context = new ImageCreationContext($duplicateSpecification);

    $this->expectException(DuplicateImageException::class);

    Image::create(
      ID::generate(),
      $userId,
      ImageAttributes::create('test.jpg', 'Test description', true),
      new ImageMetadata(1024, 'image/jpeg', 800, 600, $sha1Hash),
      $context
    );
  }

  private function createMockImageView(ID $userId, string $sha1Hash): ImageView {
    $attributes = ImageAttributes::create('existing.jpg', 'Existing image', true);
    $metadata = new ImageMetadata(1024, 'image/jpeg', 800, 600, $sha1Hash);

    $view = $this->createStub(ImageView::class);
    $view->method('getUuid')->willReturn($userId->toString());
    $view->method('getAttributes')->willReturn($attributes);
    $view->method('getMetadata')->willReturn($metadata);

    return $view;
  }

  #[Test]
  public function isOwnedByDeniesWhenUserIdIsNull(): void {
    $image = $this->createTestImage();
    $image->setUserId(null);

    $this->assertFalse($image->isOwnedBy(ID::generate()));
  }

  #[Test]
  #[Group('sc-1179')]
  public function itKeepsNoDeletedFlag(): void {
    $image = new \ReflectionClass(Image::class);

    $this->assertFalse($image->hasMethod('isDeleted'));
    $this->assertFalse($image->hasProperty('deleted'));
  }

  private function assertRecordedDeletion(Image $image, bool $preserveOnDisk): void {
    $events = $image->releaseEvents();
    $event = \end($events);

    $this->assertInstanceOf(ImageWasDeleted::class, $event);
    $this->assertSame($preserveOnDisk, $event->preserveOnDisk);
  }

  private function createTestImage(
    ?ID              $userId = null,
    ?ImageAttributes $attributes = null,
    ?ImageMetadata   $metadata = null
  ): Image {
    $id = ID::generate();
    $userId = $userId ?? ID::generate();
    $attributes = $attributes ?? ImageAttributes::create('test.jpg', 'Test description', true);
    $metadata = $metadata ?? new ImageMetadata(1024, 'image/jpeg', 800, 600);

    return Image::create($id, $userId, $attributes, $metadata);
  }
}
