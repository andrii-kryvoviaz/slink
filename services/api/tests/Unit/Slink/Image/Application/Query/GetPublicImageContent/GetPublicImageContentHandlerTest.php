<?php

declare(strict_types=1);

namespace Unit\Slink\Image\Application\Query\GetPublicImageContent;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Query\GetPublicImageContent\GetPublicImageContentHandler;
use Slink\Image\Application\Query\GetPublicImageContent\GetPublicImageContentQuery;
use Slink\Image\Application\Service\ImageContentLoader;
use Slink\Image\Domain\ValueObject\ImageContent;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\ValueObject\ImageAttributes;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Support\AccessSeams;
use Tests\Support\VisibilitySeams;

#[Group('sc-1711')]
final class GetPublicImageContentHandlerTest extends TestCase {
  use AccessSeams;
  use VisibilitySeams;

  private ImageRepositoryInterface&Stub $repository;
  private ImageContentLoader&Stub $loader;

  public function setUp(): void {
    parent::setUp();

    $this->repository = $this->createStub(ImageRepositoryInterface::class);
    $this->loader = $this->createStub(ImageContentLoader::class);
    $this->loader->method('load')->willReturn(new ImageContent('binary-bytes', 'image/png'));
  }

  private function createHandler(bool $isPublic = true, ?ImageContentLoader $loader = null): GetPublicImageContentHandler {
    return self::assembled(
      GetPublicImageContentHandler::class,
      $this->repository,
      $loader ?? $this->loader,
      1920,
      $this->visibilityAnswering($isPublic),
    );
  }

  private function image(string $id, bool $isPublic): ImageView&Stub {
    $image = $this->createStub(ImageView::class);
    $image->method('resource')->willReturn(self::resourceFor(ResourceType::Image, ID::generate()));
    $image->method('getAttributes')->willReturn(ImageAttributes::create($id, 'description', !$isPublic));
    $image->method('getMimeType')->willReturn('image/png');
    $image->method('getFileName')->willReturn("{$id}.png");

    return $image;
  }

  #[Test]
  public function itServesPublicImage(): void {
    $imageId = 'public-image';
    $this->repository->method('oneById')->willReturnMap([
      [$imageId, $this->image($imageId, true)],
    ]);

    $result = $this->createHandler()(new GetPublicImageContentQuery($imageId));

    $this->assertInstanceOf(Item::class, $result);
    $this->assertSame('binary-bytes', $result->resource);
    $this->assertSame('image/png', $result->type);
  }

  #[Test]
  public function itThrowsNotFoundForNonPublicImage(): void {
    $imageId = 'private-image';
    $this->repository->method('oneById')->willReturnMap([
      [$imageId, $this->image($imageId, false)],
    ]);

    $handler = $this->createHandler(false);

    $this->expectException(NotFoundException::class);
    $handler(new GetPublicImageContentQuery($imageId));
  }

  #[Test]
  public function itAlwaysReturnsRevocableCache(): void {
    $imageId = 'public-image';
    $this->repository->method('oneById')->willReturnMap([
      [$imageId, $this->image($imageId, true)],
    ]);

    $result = $this->createHandler()(new GetPublicImageContentQuery($imageId));

    $this->assertEquals(CachePolicy::revocable(), $result->cachePolicy);
  }

  #[Test]
  public function itDelegatesContentRetrievalToLoaderWithMaxWidth(): void {
    $imageId = 'public-image';
    $image = $this->image($imageId, true);

    $this->repository->method('oneById')->willReturnMap([
      [$imageId, $image],
    ]);

    $loader = $this->createMock(ImageContentLoader::class);
    $loader
      ->expects($this->once())
      ->method('load')
      ->with($image, null, ['width' => 1920])
      ->willReturn(new ImageContent('delegated-bytes', 'image/png'));

    $result = $this->createHandler(loader: $loader)(new GetPublicImageContentQuery($imageId));

    $this->assertSame('delegated-bytes', $result->resource);
  }
}
