<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Query\GetPublicContent;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Query\GetPublicContent\GetPublicContentHandler;
use Slink\Media\Application\Query\GetPublicContent\GetPublicContentQuery;
use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Media\Domain\Enum\Rendition;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\ReadsItems;
use Tests\Support\AccessSeams;
use Tests\Support\VisibilitySeams;

#[Group('sc-1711')]
final class GetPublicContentHandlerTest extends TestCase {
  use ReadsItems;
  use AccessSeams;
  use VisibilitySeams;

  private MediaRepositoryInterface&Stub $repository;
  private MediaContentLoader&Stub $loader;

  public function setUp(): void {
    parent::setUp();

    $this->repository = $this->createStub(MediaRepositoryInterface::class);
    $this->loader = $this->createStub(MediaContentLoader::class);
    $this->loader->method('load')->willReturnCallback(
      static fn (MediaView $media, Variant $variant, CachePolicy $cachePolicy): Item => Item::fromStream(
        FileStream::fromString('binary-bytes'),
        'image/png',
        $cachePolicy,
      ),
    );
  }

  private function createHandler(bool $isPublic = true, ?MediaContentLoader $loader = null): GetPublicContentHandler {
    return new GetPublicContentHandler(
      $this->repository,
      $loader ?? $this->loader,
      $this->visibilityAnswering($isPublic),
    );
  }

  private function media(string $id): MediaView&Stub {
    $media = $this->createStub(MediaView::class);
    $media->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));
    $media->method('getAttributes')->willReturn(MediaAttributes::create($id, 'description'));
    $media->method('getMimeType')->willReturn('image/png');
    $media->method('getFileName')->willReturn("{$id}.png");

    return $media;
  }

  #[Test]
  #[TestWith([Rendition::Preview])]
  #[TestWith([Rendition::Thumbnail])]
  public function itServesPublicMedia(Rendition $rendition): void {
    $mediaId = 'public-media';
    $this->repository->method('oneById')->willReturnMap([
      [$mediaId, $this->media($mediaId)],
    ]);

    $result = $this->createHandler()(new GetPublicContentQuery($mediaId, $rendition));

    $this->assertInstanceOf(Item::class, $result);
    $this->assertSame('binary-bytes', self::bodyOf($result));
    $this->assertSame('image/png', $result->type);
  }

  #[Test]
  #[TestWith([Rendition::Preview])]
  #[TestWith([Rendition::Thumbnail])]
  public function itThrowsNotFoundForNonPublicMedia(Rendition $rendition): void {
    $mediaId = 'private-media';
    $this->repository->method('oneById')->willReturnMap([
      [$mediaId, $this->media($mediaId)],
    ]);

    $handler = $this->createHandler(false);

    $this->expectException(NotFoundException::class);
    $handler(new GetPublicContentQuery($mediaId, $rendition));
  }

  #[Test]
  #[TestWith([Rendition::Preview])]
  #[TestWith([Rendition::Thumbnail])]
  public function itAlwaysReturnsRevocableCache(Rendition $rendition): void {
    $mediaId = 'public-media';
    $this->repository->method('oneById')->willReturnMap([
      [$mediaId, $this->media($mediaId)],
    ]);

    $result = $this->createHandler()(new GetPublicContentQuery($mediaId, $rendition));

    $this->assertEquals(CachePolicy::revocable(), $result->cachePolicy);
  }

  #[Test]
  #[TestWith([Rendition::Preview, new Variant(parameters: ['width' => 1920])])]
  #[TestWith([Rendition::Thumbnail, new Variant('webp', ['width' => 80, 'height' => 80, 'crop' => true])])]
  public function itDelegatesContentRetrievalToLoaderWithRenditionVariant(Rendition $rendition, Variant $variant): void {
    $mediaId = 'public-media';
    $media = $this->media($mediaId);

    $this->repository->method('oneById')->willReturnMap([
      [$mediaId, $media],
    ]);

    $loader = $this->createMock(MediaContentLoader::class);
    $loader
      ->expects($this->once())
      ->method('load')
      ->with($media, $variant)
      ->willReturn(Item::fromStream(FileStream::fromString('delegated-bytes'), 'image/png'));

    $result = $this->createHandler(loader: $loader)(new GetPublicContentQuery($mediaId, $rendition));

    $this->assertSame('delegated-bytes', self::bodyOf($result));
  }

  #[Test]
  #[Group('sc-1026')]
  public function itPassesTheExtensionOfTheAddressOn(): void {
    $media = $this->media('public-media');
    $this->repository->method('oneById')->willReturn($media);

    $loader = $this->createMock(MediaContentLoader::class);
    $loader
      ->expects($this->once())
      ->method('load')
      ->with($media, new Variant(parameters: ['width' => 1920]), CachePolicy::revocable(), 'webp')
      ->willReturn(Item::fromStream(FileStream::fromString('bytes'), 'image/webp'));

    $this->createHandler(loader: $loader)(new GetPublicContentQuery('public-media', Rendition::Preview, 'webp'));
  }
}
