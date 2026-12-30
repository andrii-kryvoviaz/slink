<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Query\GetMediaContent;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Slink\Image\Domain\ValueObject\Transformation;
use Slink\Media\Application\Query\GetMediaContent\GetMediaContentHandler;
use Slink\Media\Application\Query\GetMediaContent\GetMediaContentQuery;
use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Media\Domain\Exception\UnknownVariantException;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Share\Domain\ValueObject\ShareAccessContext;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Tests\Support\ReadsItems;

final class GetMediaContentHandlerTest extends TestCase {
  use ReadsItems;

  private const string OWNER = '11111111-1111-1111-1111-111111111111';

  private MediaRepositoryInterface&Stub $repository;
  private AuthorizationCheckerInterface&Stub $access;
  private MediaContentLoader&Stub $loader;

  public function setUp(): void {
    parent::setUp();

    $this->repository = $this->createStub(MediaRepositoryInterface::class);
    $this->access = $this->createStub(AuthorizationCheckerInterface::class);
    $this->loader = $this->createStub(MediaContentLoader::class);

    $this->access->method('isGranted')->willReturn(true);
    self::reads($this->loader);
    $this->loader->method('load')->willReturnCallback(
      static fn (MediaView $media, Variant $variant, CachePolicy $cachePolicy): Item => Item::fromStream(
        FileStream::fromString('bytes'),
        'image/jpeg',
        $cachePolicy,
      ),
    );
  }

  private function createHandler(): GetMediaContentHandler {
    return new GetMediaContentHandler(
      $this->repository,
      $this->access,
      $this->loader,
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
    self::reads($loader);
    $loader
      ->expects($this->once())
      ->method('load')
      ->with($image, new Variant('webp'))
      ->willReturn(Item::fromStream(FileStream::fromString('converted'), 'image/webp'));

    $handler = new GetMediaContentHandler(
      $this->repository,
      $this->access,
      $loader,
    );

    $result = $handler(new GetMediaContentQuery()->withMediaId($fileName)->withFormat('webp'));

    $this->assertEquals('image/webp', $result->type);
    $this->assertSame('converted', self::bodyOf($result));
  }

  #[Test]
  public function itForwardsRequestedTransformsToLoader(): void {
    $fileName = 'transform-test';

    $image = $this->createStub(MediaView::class);
    $image->method('getFileName')->willReturn($fileName);
    $image->method('getMimeType')->willReturn('image/jpeg');
    $image->method('getAttributes')->willReturn(MediaAttributes::create($fileName, ''));

    $this->repository->method('oneById')->willReturn($image);

    $loader = $this->createMock(MediaContentLoader::class);
    self::reads($loader);
    $loader
      ->expects($this->once())
      ->method('load')
      ->with($image, new Variant(parameters: ['width' => 100]))
      ->willReturn(Item::fromStream(FileStream::fromString('bytes'), 'image/jpeg'));

    $handler = new GetMediaContentHandler(
      $this->repository,
      $this->access,
      $loader,
    );

    $handler(new GetMediaContentQuery(s: 'sig')->withMediaId($fileName)->withParameters(['width' => '100']));
  }

  /**
   * @param array<string, string> $query
   * @param array<string, int> $parameters
   */
  #[Test]
  #[TestWith(['jpg', [], []])]
  #[TestWith(['webp', ['width' => '300'], ['width' => 300]])]
  public function itAuthorizesTheVariantItLoads(string $format, array $query, array $parameters): void {
    $image = $this->createStub(MediaView::class);
    $this->repository->method('oneById')->willReturn($image);

    $authorized = null;
    $signature = null;
    $this->access = $this->createStub(AuthorizationCheckerInterface::class);
    $this->access->method('isGranted')->willReturnCallback(
      static function (mixed $attribute, mixed $subject) use (&$authorized, &$signature): bool {
        self::assertInstanceOf(ShareAccessContext::class, $subject);
        $authorized = $subject->variant;
        $signature = $subject->signature;

        return true;
      },
    );

    $loaded = null;
    $this->loader = $this->createStub(MediaContentLoader::class);
    self::reads($this->loader);
    $this->loader->method('load')->willReturnCallback(
      static function (MediaView $media, Variant $variant) use (&$loaded): Item {
        $loaded = $variant;

        return Item::fromStream(FileStream::fromString('bytes'), 'image/jpeg');
      },
    );

    $this->createHandler()(new GetMediaContentQuery(s: 'sig')->withMediaId('variant-test')->withFormat($format)->withParameters($query));

    self::assertEquals(new Variant($format, $parameters), $authorized);
    self::assertEquals($loaded, $authorized);
    self::assertSame('sig', $signature);
  }

  #[Test]
  #[TestWith(['width', 'abc'])]
  #[TestWith(['width', '-5'])]
  #[TestWith(['filter', 'blur'])]
  public function aQueryItCannotReadIsNotFoundAndOnlyTheOwnerLearnsWhy(string $field, string $value): void {
    $image = $this->createStub(MediaView::class);
    $image->method('isOwnedBy')->willReturnCallback(static fn (?ID $userId): bool => $userId?->toString() === self::OWNER);
    $this->repository->method('oneById')->willReturn($image);
    $query = new GetMediaContentQuery()->withMediaId('broken')->withFormat('png')->withParameters([$field => $value]);

    try {
      $this->createHandler()($query->withUserId(self::OWNER));
      self::fail('The query was accepted.');
    } catch (UnknownVariantException $exception) {
      self::assertSame($field, $exception->getProperty());
    }

    $this->expectExceptionObject(new NotFoundException());
    $this->createHandler()($query);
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

  private static function reads(MediaContentLoader&Stub $loader): void {
    $loader->method('read')->willReturnCallback(
      static fn (MediaView $media, ?string $extension, array $query): Variant => new Variant($extension, Transformation::fromQuery($query)->parameters()),
    );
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
