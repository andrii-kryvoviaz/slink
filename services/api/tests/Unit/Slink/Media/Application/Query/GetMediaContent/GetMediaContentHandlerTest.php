<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Query\GetMediaContent;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Query\GetMediaContent\GetMediaContentHandler;
use Slink\Media\Application\Query\GetMediaContent\GetMediaContentQuery;
use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Share\Domain\Service\ShareUrlBuilderInterface;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\Service\UrlSignatureInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Tests\Support\ReadsItems;

final class GetMediaContentHandlerTest extends TestCase {
  use ReadsItems;

  private MediaRepositoryInterface&Stub $repository;
  private ShareUrlBuilderInterface&Stub $shareUrlBuilder;
  private AuthorizationCheckerInterface&Stub $access;
  private MediaContentLoader&Stub $loader;
  private UrlSignatureInterface&Stub $signature;

  public function setUp(): void {
    parent::setUp();

    $this->repository = $this->createStub(MediaRepositoryInterface::class);
    $this->shareUrlBuilder = $this->createStub(ShareUrlBuilderInterface::class);
    $this->access = $this->createStub(AuthorizationCheckerInterface::class);
    $this->loader = $this->createStub(MediaContentLoader::class);
    $this->signature = $this->createStub(UrlSignatureInterface::class);

    $this->shareUrlBuilder->method('buildTargetPath')->willReturn(TargetPath::fromString('/image/test.jpg'));
    $this->access->method('isGranted')->willReturn(true);
    $this->loader->method('load')->willReturnCallback(
      static fn (MediaView $media, ?string $format, array $transforms, CachePolicy $cachePolicy): Item => Item::fromStream(
        FileStream::fromString('bytes'),
        'image/jpeg',
        $cachePolicy,
      ),
    );
    $this->signature->method('verify')->willReturn(true);
  }

  private function createHandler(): GetMediaContentHandler {
    return new GetMediaContentHandler(
      $this->repository,
      $this->access,
      $this->shareUrlBuilder,
      $this->loader,
      $this->signature,
    );
  }

  #[Test]
  public function itThrowsNotFoundWhenAccessDenied(): void {
    $fileName = 'test-file-name';

    $this->access = $this->createStub(AuthorizationCheckerInterface::class);
    $this->access->method('isGranted')->willReturn(false);

    $image = $this->createStub(MediaView::class);
    $image->method('getFileName')->willReturn((string) $fileName);
    $image->method('getMimeType')->willReturn('image/jpeg');

    $this->repository->method('oneById')->willReturn($image);

    $this->expectException(NotFoundException::class);
    $this->createHandler()(new GetMediaContentQuery()->withMediaId($fileName));
  }

  #[Test]
  public function itForwardsRequestedFormatToLoader(): void {
    $imageId = 'test-file-name';
    $fileName = $imageId;

    $image = $this->createStub(MediaView::class);
    $image->method('getFileName')->willReturn('test-file-name.png');
    $image->method('getMimeType')->willReturn('image/png');
    $image->method('getAttributes')->willReturn(MediaAttributes::create($imageId, ''));

    $this->repository->method('oneById')->willReturn($image);

    $loader = $this->createMock(MediaContentLoader::class);
    $loader
      ->expects($this->once())
      ->method('load')
      ->with($image, 'webp', $this->callback(static fn (mixed $v): bool => is_array($v)))
      ->willReturn(Item::fromStream(FileStream::fromString('converted'), 'image/webp'));

    $handler = new GetMediaContentHandler(
      $this->repository,
      $this->access,
      $this->shareUrlBuilder,
      $loader,
      $this->signature,
    );

    $result = $handler(new GetMediaContentQuery()->withMediaId($fileName)->withFormat('webp'));

    $this->assertEquals('image/webp', $result->type);
    $this->assertSame('converted', self::bodyOf($result));
  }

  #[Test]
  public function itAppliesTransformsWhenSignatureValid(): void {
    $fileName = 'transform-test';

    $image = $this->createStub(MediaView::class);
    $image->method('getFileName')->willReturn($fileName);
    $image->method('getMimeType')->willReturn('image/jpeg');
    $image->method('getAttributes')->willReturn(MediaAttributes::create($fileName, ''));

    $this->repository->method('oneById')->willReturn($image);

    $signature = $this->createStub(UrlSignatureInterface::class);
    $signature->method('verify')->willReturn(true);

    $loader = $this->createMock(MediaContentLoader::class);
    $loader
      ->expects($this->once())
      ->method('load')
      ->with(
        $image,
        null,
        $this->callback(static fn (array $params): bool => ($params['width'] ?? null) === 100),
      )
      ->willReturn(Item::fromStream(FileStream::fromString('bytes'), 'image/jpeg'));

    $handler = new GetMediaContentHandler(
      $this->repository,
      $this->access,
      $this->shareUrlBuilder,
      $loader,
      $signature,
    );

    $handler(new GetMediaContentQuery(width: 100, s: 'sig')->withMediaId($fileName));
  }

  #[Test]
  public function itThrowsNotFoundWhenSignatureMissing(): void {
    $fileName = 'transform-test';

    $image = $this->createStub(MediaView::class);
    $image->method('getFileName')->willReturn($fileName);
    $image->method('getMimeType')->willReturn('image/jpeg');
    $image->method('getAttributes')->willReturn(MediaAttributes::create($fileName, ''));

    $this->repository->method('oneById')->willReturn($image);

    $loader = $this->createMock(MediaContentLoader::class);
    $loader->expects($this->never())->method('load');

    $handler = new GetMediaContentHandler(
      $this->repository,
      $this->access,
      $this->shareUrlBuilder,
      $loader,
      $this->signature,
    );

    $this->expectException(NotFoundException::class);
    $handler(new GetMediaContentQuery(width: 100)->withMediaId($fileName));
  }

  #[Test]
  public function itThrowsNotFoundWhenSignatureInvalid(): void {
    $fileName = 'transform-test';

    $image = $this->createStub(MediaView::class);
    $image->method('getFileName')->willReturn($fileName);
    $image->method('getMimeType')->willReturn('image/jpeg');
    $image->method('getAttributes')->willReturn(MediaAttributes::create($fileName, ''));

    $this->repository->method('oneById')->willReturn($image);

    $signature = $this->createStub(UrlSignatureInterface::class);
    $signature->method('verify')->willReturn(false);

    $loader = $this->createMock(MediaContentLoader::class);
    $loader->expects($this->never())->method('load');

    $handler = new GetMediaContentHandler(
      $this->repository,
      $this->access,
      $this->shareUrlBuilder,
      $loader,
      $signature,
    );

    $this->expectException(NotFoundException::class);
    $handler(new GetMediaContentQuery(width: 100, s: 'bad-sig')->withMediaId($fileName));
  }

  #[Test]
  public function itSelectsRevocableCacheForPublicImageViewedByGuest(): void {
    $result = $this->serveForCache(isPublic: true);

    $this->assertEquals(CachePolicy::revocable(), $result->cachePolicy);
  }

  #[Test]
  public function itSelectsPrivateImmutableCacheForOwnerViewingOwnPublicImage(): void {
    $ownerId = '11111111-1111-1111-1111-111111111111';
    $result = $this->serveForCache(
      isPublic: true,
      ownerId: $ownerId,
      viewerId: $ownerId,
    );

    $this->assertEquals(CachePolicy::privateImmutable(), $result->cachePolicy);
  }

  #[Test]
  public function itSelectsPrivateImmutableCacheForOwnerViewingOwnPrivateImage(): void {
    $ownerId = '11111111-1111-1111-1111-111111111111';
    $result = $this->serveForCache(
      isPublic: false,
      ownerId: $ownerId,
      viewerId: $ownerId,
    );

    $this->assertEquals(CachePolicy::privateImmutable(), $result->cachePolicy);
  }

  #[Test]
  public function itSelectsRevocableCacheForAuthenticatedNonOwner(): void {
    $result = $this->serveForCache(
      isPublic: false,
      ownerId: '11111111-1111-1111-1111-111111111111',
      viewerId: '22222222-2222-2222-2222-222222222222',
    );

    $this->assertEquals(CachePolicy::revocable(), $result->cachePolicy);
  }

  private function serveForCache(
    bool $isPublic,
    ?string $ownerId = null,
    ?string $viewerId = null,
  ): Item {
    $fileName = 'cache-test';

    $user = null;
    if ($ownerId !== null) {
      $user = $this->createStub(UserView::class);
      $user->method('getUuid')->willReturn($ownerId);
    }

    $image = $this->createStub(MediaView::class);
    $image->method('getFileName')->willReturn((string) $fileName);
    $image->method('getMimeType')->willReturn('image/jpeg');
    $image->method('getUser')->willReturn($user);
    $image->method('getAttributes')->willReturn(MediaAttributes::create((string) $fileName, ''));
    $image
      ->method('isOwnedBy')
      ->willReturnCallback(fn (?ID $userId): bool => $ownerId !== null && $userId?->toString() === $ownerId);

    $this->repository->method('oneById')->willReturn($image);

    return $this->createHandler()(new GetMediaContentQuery()->withMediaId($fileName)->withUserId($viewerId));
  }
}
