<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Domain\Specification;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\Exception\DuplicateImageException;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\Specification\ImageDuplicateSpecification;
use Slink\Media\Domain\Service\MediaHashCalculatorInterface;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\MemoryProvider;

#[Group('sc-1215')]
#[Group('sc-1227')]
final class ImageDuplicateSpecificationTest extends TestCase {
  #[Test]
  public function itThrowsExceptionWhenDuplicateFoundForSameUser(): void {
    $userId = ID::generate();
    $sha1Hash = 'test_hash';

    $existingImage = $this->createMockImageView($userId, $sha1Hash);

    $repository = $this->createMock(ImageRepositoryInterface::class);
    $repository->expects($this->once())
      ->method('findBySha1Hash')
      ->with($sha1Hash, $userId)
      ->willReturn($existingImage);

    $configurationProvider = new MemoryProvider(['media.enableDeduplication' => true]);

    $specification = new ImageDuplicateSpecification($repository, $configurationProvider);

    $this->expectException(DuplicateImageException::class);

    $specification->ensureNoDuplicate($this->metadata($sha1Hash), $userId);
  }

  #[Test]
  public function itAllowsUploadWhenNoDuplicateFoundForSameUser(): void {
    $userId = ID::generate();
    $sha1Hash = 'test_hash';

    $repository = $this->createMock(ImageRepositoryInterface::class);
    $repository->expects($this->once())
      ->method('findBySha1Hash')
      ->with($sha1Hash, $userId)
      ->willReturn(null);

    $configurationProvider = new MemoryProvider(['media.enableDeduplication' => true]);

    $specification = new ImageDuplicateSpecification($repository, $configurationProvider);

    $specification->ensureNoDuplicate($this->metadata($sha1Hash), $userId);

    // Test passes if no exception is thrown
  }

  #[Test]
  public function itAllowsUploadForGuestUserEvenWithSameHash(): void {
    $sha1Hash = 'test_hash';

    $repository = $this->createMock(ImageRepositoryInterface::class);
    $repository->expects($this->once())
      ->method('findBySha1Hash')
      ->with($sha1Hash, null)
      ->willReturn(null);

    $configurationProvider = new MemoryProvider(['media.enableDeduplication' => true]);

    $specification = new ImageDuplicateSpecification($repository, $configurationProvider);

    $specification->ensureNoDuplicate($this->metadata($sha1Hash), null);
  }

  #[Test]
  public function itSkipsDuplicateCheckWhenDeduplicationIsDisabled(): void {
    $userId = ID::generate();
    $sha1Hash = 'test_hash';

    $repository = $this->createMock(ImageRepositoryInterface::class);
    $repository->expects($this->never())
      ->method('findBySha1Hash');

    $configurationProvider = new MemoryProvider(['media.enableDeduplication' => false]);

    $specification = new ImageDuplicateSpecification($repository, $configurationProvider);

    $specification->ensureNoDuplicate($this->metadata($sha1Hash), $userId);
  }

  #[Test]
  public function itSkipsDuplicateCheckWhenTheMetadataHasNoHash(): void {
    $repository = $this->createMock(ImageRepositoryInterface::class);
    $repository->expects($this->never())
      ->method('findBySha1Hash');

    $configurationProvider = new MemoryProvider(['media.enableDeduplication' => true]);

    $specification = new ImageDuplicateSpecification($repository, $configurationProvider);

    $specification->ensureNoDuplicate($this->metadata(null), ID::generate());
  }

  #[Test]
  public function itDefaultsToEnabledWhenConfigurationIsNull(): void {
    $userId = ID::generate();
    $sha1Hash = 'test_hash';

    $repository = $this->createMock(ImageRepositoryInterface::class);
    $repository->expects($this->once())
      ->method('findBySha1Hash')
      ->with($sha1Hash, $userId)
      ->willReturn(null);

    $configurationProvider = new MemoryProvider(['media.enableDeduplication' => null]);

    $specification = new ImageDuplicateSpecification($repository, $configurationProvider);

    $specification->ensureNoDuplicate($this->metadata($sha1Hash), $userId);
  }

  private function createMockImageView(ID $userId, string $sha1Hash): MediaView {
    $attributes = MediaAttributes::create('existing.jpg', 'Existing image', true);

    $view = $this->createStub(MediaView::class);
    $view->method('getUuid')->willReturn($userId->toString());
    $view->method('getAttributes')->willReturn($attributes);
    $view->method('getMetadata')->willReturn($this->metadata($sha1Hash));

    return $view;
  }

  private function metadata(?string $sha1Hash): MediaMetadata {
    return new MediaMetadata(1024, 'image/jpeg', new Image(800, 600), $sha1Hash);
  }
}