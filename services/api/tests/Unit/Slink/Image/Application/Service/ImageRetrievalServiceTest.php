<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Image\Application\Service;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Service\ImageRetrievalService;
use Slink\Image\Domain\Service\ImageTransformerInterface;
use Slink\Image\Domain\ValueObject\ImageOptions;
use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;

final class ImageRetrievalServiceTest extends TestCase {
  private StorageInterface&MockObject $storage;
  private StoreInterface&MockObject $images;
  private StoreInterface&MockObject $cache;
  private ImageTransformerInterface&MockObject $transformer;
  private ImageRetrievalService $service;

  /**
   * @throws Exception
   */
  protected function setUp(): void {
    parent::setUp();

    $this->images = $this->createMock(StoreInterface::class);
    $this->cache = $this->createMock(StoreInterface::class);
    $this->storage = $this->createMock(StorageInterface::class);
    $this->storage->method('images')->willReturn($this->images);
    $this->storage->method('cache')->willReturn($this->cache);
    $this->transformer = $this->createMock(ImageTransformerInterface::class);

    $this->service = new ImageRetrievalService($this->storage, $this->transformer);
  }

  #[Test]
  #[AllowMockObjectsWithoutExpectations]
  public function itReturnsRawImageWhenNotModified(): void {
    $imageOptions = ImageOptions::fromPayload([
      'fileName' => 'test.jpg',
      'mimeType' => 'image/jpeg',
    ]);

    $this->images
      ->expects($this->once())
      ->method('read')
      ->with(Key::parse('test.jpg'))
      ->willReturn('raw bytes');

    $this->transformer
      ->expects($this->never())
      ->method('transform');

    $this->assertSame('raw bytes', $this->service->getImage($imageOptions));
  }

  #[Test]
  #[AllowMockObjectsWithoutExpectations]
  public function itReturnsCachedBytesOnCacheHitWithoutReprocessing(): void {
    $imageOptions = ImageOptions::fromPayload([
      'fileName' => 'test.jpg',
      'mimeType' => 'image/jpeg',
      'width' => 400,
    ]);
    $key = Key::parse('test-w400.jpg');

    $this->cache
      ->expects($this->once())
      ->method('has')
      ->with($key)
      ->willReturn(true);

    $this->transformer
      ->expects($this->never())
      ->method('transform');

    $this->cache
      ->expects($this->once())
      ->method('read')
      ->with($key)
      ->willReturn('cached bytes');

    $this->assertSame('cached bytes', $this->service->getImage($imageOptions));
  }

  #[Test]
  public function itTransformsOnCacheMissThenCachesAndReturnsBytes(): void {
    $imageOptions = ImageOptions::fromPayload([
      'fileName' => 'test.jpg',
      'mimeType' => 'image/jpeg',
      'width' => 400,
    ]);
    $key = Key::parse('test-w400.jpg');

    $resource = fopen('php://temp', 'r+b');
    $this->assertIsResource($resource);
    $stream = new FileStream($resource);
    $source = FileSource::fromStream($stream);

    $this->cache
      ->expects($this->once())
      ->method('has')
      ->with($key)
      ->willReturn(false);

    $this->images
      ->expects($this->once())
      ->method('source')
      ->with(Key::parse('test.jpg'))
      ->willReturn($source);

    $this->transformer
      ->expects($this->once())
      ->method('transform')
      ->with($source, $imageOptions)
      ->willReturn('transformed bytes');

    $this->cache
      ->expects($this->once())
      ->method('write')
      ->with($key, 'transformed bytes');

    $this->cache
      ->expects($this->never())
      ->method('read');

    $this->assertSame('transformed bytes', $this->service->getImage($imageOptions));
  }
}
