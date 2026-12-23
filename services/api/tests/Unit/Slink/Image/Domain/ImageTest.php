<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Context\ImageCreationContext;
use Slink\Image\Domain\Exception\DuplicateImageException;
use Slink\Image\Domain\Image;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\Service\ImageHashCalculatorInterface;
use Slink\Image\Domain\Specification\ImageDuplicateSpecification;
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Image\Domain\ValueObject\ImageFile;
use Slink\Image\Domain\ValueObject\ImageMetadata;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\MemoryProvider;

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
    $this->assertFalse($image->isDeleted());
  }

  #[Test]
  public function itUpdatesAttributes(): void {
    $image = $this->createTestImage();
    $newAttributes = ImageAttributes::create('updated.jpg', 'Updated description', false);

    $image->updateAttributes($newAttributes);

    $this->assertEquals($newAttributes, $image->getAttributes());
  }

  #[Test]
  public function itAddsView(): void {
    $image = $this->createTestImage();
    $originalViews = $image->getAttributes()->getViews();

    $image->addView();

    $this->assertEquals(($originalViews ?? 0) + 1, $image->getAttributes()->getViews());
  }

  #[Test]
  public function itDeletesImage(): void {
    $userId = ID::generate();
    $image = $this->createTestImage($userId);

    $image->delete($userId);

    $this->assertTrue($image->isDeleted());
  }

  #[Test]
  public function itDeletesImageWithPreserveFlag(): void {
    $userId = ID::generate();
    $image = $this->createTestImage($userId);

    $image->delete($userId, true);

    $this->assertTrue($image->isDeleted());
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
    $imageFile = $this->createMockImageFile();
    $sha1Hash = 'duplicate_hash';

    $existingImage = $this->createMockImageView($userId, $sha1Hash);

    $repository = $this->createMock(ImageRepositoryInterface::class);
    $repository->expects($this->once())
      ->method('findBySha1Hash')
      ->with($sha1Hash, $userId)
      ->willReturn($existingImage);

    $hashCalculator = $this->createMock(ImageHashCalculatorInterface::class);
    $hashCalculator->expects($this->once())
      ->method('calculateFromImageFile')
      ->with($imageFile)
      ->willReturn($sha1Hash);

    $configurationProvider = new MemoryProvider(['image.enableDeduplication' => true]);

    $duplicateSpecification = new ImageDuplicateSpecification($repository, $hashCalculator, $configurationProvider);
    $context = new ImageCreationContext($duplicateSpecification);

    $this->expectException(DuplicateImageException::class);

    Image::create(
      ID::generate(),
      $userId,
      ImageAttributes::create('test.jpg', 'Test description', true),
      new ImageMetadata(1024, 'image/jpeg', 800, 600, $sha1Hash),
      $context,
      $imageFile
    );
  }

  private function createMockImageFile(): ImageFile {
    return new ImageFile(
      pathname: '/tmp/test.jpg',
      mimeType: 'image/jpeg',
      extension: 'jpg',
      size: 1024
    );
  }

  private function createMockImageView(ID $userId, string $sha1Hash): ImageView {
    $attributes = ImageAttributes::create('existing.jpg', 'Existing image', true);
    $metadata = new ImageMetadata(1024, 'image/jpeg', 800, 600, $sha1Hash);

    return new ImageView(
      $userId->toString(),
      null,
      $attributes,
      $metadata
    );
  }

  #[Test]
  public function isOwnedByDeniesWhenUserIdIsNull(): void {
    $image = $this->createTestImage();
    $image->setUserId(null);

    $this->assertFalse($image->isOwnedBy(ID::generate()));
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
