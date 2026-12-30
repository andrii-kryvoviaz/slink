<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Domain\Exception;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Domain\Exception\DuplicateMediaException;
use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\User\Infrastructure\ReadModel\View\UserView;

#[Group('sc-1215')]
final class DuplicateMediaExceptionTest extends TestCase {
  #[Test]
  public function itFormatsUploadDateCorrectly(): void {
    $imageView = $this->createImageView(null, 'date-test.jpg');

    $exception = new DuplicateMediaException($imageView);

    $message = $exception->getMessage();
    
    $this->assertStringContainsString('test-uuid-123', $message);
    $this->assertStringContainsString('Image already exists', $message);
    
    $uploadedAt = $exception->getUploadedAt();
    $this->assertNotEmpty($uploadedAt);
    
    $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $uploadedAt);
  }

  #[Test]
  public function itProvidesCorrectProperty(): void {
    $imageView = $this->createImageView(null, 'property-test.jpg');

    $exception = new DuplicateMediaException($imageView);

    $this->assertEquals('duplicate_image', $exception->getProperty());
  }

  #[Test]
  public function itProvidesCustomDataForFrontend(): void {
    $imageView = $this->createImageView(null, 'custom-data-test.jpg');
    $exception = new DuplicateMediaException($imageView);
    
    $customData = $exception->toPayload();
    
    $this->assertArrayHasKey('imageId', $customData);
    $this->assertArrayHasKey('uploadedAt', $customData);
    $this->assertArrayHasKey('existingImageUrl', $customData);
    $this->assertEquals($imageView->getUuid(), $customData['imageId']);
    $this->assertStringContainsString('/info/', $customData['existingImageUrl']);
  }

  private function createImageView(?UserView $user, string $fileName, ?string $sha1Hash = 'default_hash'): MediaView {
    $attributes = MediaAttributes::create($fileName, 'Test description');
    $metadata = new MediaMetadata(1024, 'image/jpeg', new Image(new Dimensions(800, 600)), $sha1Hash);

    $view = $this->createStub(MediaView::class);
    $view->method('getUuid')->willReturn('test-uuid-123');
    $view->method('getUser')->willReturn($user);
    $view->method('getResource')->willReturn(new ResourceView('test-uuid-123', ResourceType::Image, $user, 0, DateTime::now()));
    $view->method('getAttributes')->willReturn($attributes);
    $view->method('getMetadata')->willReturn($metadata);

    return $view;
  }
}