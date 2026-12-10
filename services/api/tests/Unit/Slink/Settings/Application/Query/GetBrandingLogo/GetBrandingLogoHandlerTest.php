<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Settings\Application\Query\GetBrandingLogo;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Application\Query\GetBrandingLogo\GetBrandingLogoHandler;
use Slink\Settings\Application\Query\GetBrandingLogo\GetBrandingLogoQuery;
use Slink\Settings\Domain\Enum\BrandingLogoFormat;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Domain\Exception\NotFoundException as DomainNotFoundException;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Infrastructure\Exception\NotFoundException;

final class GetBrandingLogoHandlerTest extends TestCase {
  #[Test]
  public function itServesSvgWithoutProbingPng(): void {
    $images = $this->createMock(StoreInterface::class);
    $images
      ->expects($this->once())
      ->method('read')
      ->with(BrandingLogoFormat::Svg->key())
      ->willReturn('<svg/>');
    $storage = $this->storage($images);

    $item = new GetBrandingLogoHandler($storage)(new GetBrandingLogoQuery());

    $this->assertSame('<svg/>', $item->resource);
    $this->assertSame(BrandingLogoFormat::Svg->mimeType(), $item->type);
  }

  #[Test]
  public function itFallsBackToPngWhenSvgIsMissing(): void {
    $images = $this->createStub(StoreInterface::class);
    $images
      ->method('read')
      ->willReturnCallback(fn (Key $key): ?string => $key == BrandingLogoFormat::Png->key() ? 'png-bytes' : null);
    $storage = $this->storage($images);

    $item = new GetBrandingLogoHandler($storage)(new GetBrandingLogoQuery());

    $this->assertSame('png-bytes', $item->resource);
    $this->assertSame(BrandingLogoFormat::Png->mimeType(), $item->type);
  }

  #[Test]
  public function itFallsBackToPngWhenSvgReadFails(): void {
    $images = $this->createStub(StoreInterface::class);
    $images
      ->method('read')
      ->willReturnCallback(function (Key $key): string {
        if ($key == BrandingLogoFormat::Svg->key()) {
          throw new DomainNotFoundException();
        }

        return 'png-bytes';
      });
    $storage = $this->storage($images);

    $item = new GetBrandingLogoHandler($storage)(new GetBrandingLogoQuery());

    $this->assertSame(BrandingLogoFormat::Png->mimeType(), $item->type);
  }

  #[Test]
  public function itAppliesImmutableCachePolicyForVersionedRequests(): void {
    $images = $this->createStub(StoreInterface::class);
    $images->method('read')->willReturn('<svg/>');
    $storage = $this->storage($images);

    $item = new GetBrandingLogoHandler($storage)(new GetBrandingLogoQuery(versioned: true));

    $this->assertEquals(CachePolicy::publicImmutable(), $item->cachePolicy);
  }

  #[Test]
  public function itAppliesRevocableCachePolicyForUnversionedRequests(): void {
    $images = $this->createStub(StoreInterface::class);
    $images->method('read')->willReturn('<svg/>');
    $storage = $this->storage($images);

    $item = new GetBrandingLogoHandler($storage)(new GetBrandingLogoQuery(versioned: false));

    $this->assertEquals(CachePolicy::revocable(), $item->cachePolicy);
  }

  #[Test]
  public function itThrowsNotFoundWhenNoLogoExists(): void {
    $images = $this->createMock(StoreInterface::class);
    $images
      ->expects($this->exactly(2))
      ->method('read')
      ->willReturn(null);
    $storage = $this->storage($images);

    $this->expectException(NotFoundException::class);

    (new GetBrandingLogoHandler($storage))(new GetBrandingLogoQuery());
  }

  private function storage(StoreInterface $images): StorageInterface {
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('images')->willReturn($images);

    return $storage;
  }
}
