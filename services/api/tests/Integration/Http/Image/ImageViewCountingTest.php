<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1203')]
#[Group('sc-1215')]
#[Group('sc-1230')]
final class ImageViewCountingTest extends HttpTestCase {
  private const string UNKNOWN_ID = '11111111-2222-4333-8444-555555555555';

  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'allowGuestUploads' => true]);
    $this->createUser('count-owner@local.test', 'countowner', self::PASSWORD);
    $this->createUser('count-non-owner@local.test', 'countnonowner', self::PASSWORD);
    $this->ownerToken = $this->login('countowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('countnonowner', self::PASSWORD);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function contentRoutes(): iterable {
    yield 'image' => ['image'];
    yield 'public image' => ['public'];
    yield 'collection item' => ['collection'];
  }

  private function contentPath(string $route, string $imageId): string {
    return match ($route) {
      'image' => $this->publishedShareOf($imageId),
      'public' => \sprintf('/api/media/public/%s.png', $imageId),
      'collection' => \sprintf(
        '/api/media/collection/%s/items/%s.png',
        $this->sharedCollectionHolding($imageId),
        $imageId,
      ),
      default => self::fail('Unknown route ' . $route),
    };
  }

  private function publishedShareOf(string $imageId): string {
    $this->publishShare($this->ownerToken, $this->createImageShare($this->ownerToken, $imageId));

    return \sprintf('/api/image/%s.png', $imageId);
  }

  private function sharedCollectionHolding(string $imageId): string {
    $collectionId = $this->createCollection($this->ownerToken);
    $this->addImageToCollection($this->ownerToken, $collectionId, $imageId);
    $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $collectionId));

    return $collectionId;
  }

  private function views(string $imageId): int {
    return (int) $this->resourceColumn($imageId, 'views');
  }

  private function guestImage(): string {
    $this->client->request('POST', '/api/media', ['isPublic' => 'true'], ['image' => $this->sampleImage()]);
    self::assertContains($this->client->getResponse()->getStatusCode(), [200, 201]);

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  #[Test]
  #[DataProvider('contentRoutes')]
  public function theOwnersOwnViewDoesNotCount(string $route): void {
    $imageId = $this->uploadImage($this->ownerToken, true);

    self::assertSame(200, $this->apiRequest('GET', $this->contentPath($route, $imageId), $this->ownerToken));

    self::assertSame(0, $this->views($imageId));
  }

  #[Test]
  #[DataProvider('contentRoutes')]
  public function aNonOwnersViewCounts(string $route): void {
    $imageId = $this->uploadImage($this->ownerToken, true);

    self::assertSame(200, $this->apiRequest('GET', $this->contentPath($route, $imageId), $this->nonOwnerToken));

    self::assertSame(1, $this->views($imageId));
  }

  #[Test]
  #[DataProvider('contentRoutes')]
  public function anAnonymousViewCounts(string $route): void {
    $imageId = $this->uploadImage($this->ownerToken, true);

    self::assertSame(200, $this->apiRequest('GET', $this->contentPath($route, $imageId)));

    self::assertSame(1, $this->views($imageId));
  }

  /**
   * @return iterable<string, array{string, array<string, string>, int, int}>
   */
  public static function partialRequests(): iterable {
    foreach (self::contentRoutes() as $name => [$route]) {
      yield $name . ', first bytes' => [$route, ['HTTP_RANGE' => 'bytes=0-9'], 206, 1];
      yield $name . ', whole file as a range' => [$route, ['HTTP_RANGE' => 'bytes=0-'], 206, 1];
      yield $name . ', ignored range' => [$route, ['HTTP_RANGE' => 'bytes=0-9,20-29'], 200, 1];
      yield $name . ', range ignored for If-Range' => [$route, ['HTTP_RANGE' => 'bytes=10-19', 'HTTP_IF_RANGE' => '"validator"'], 200, 1];
      yield $name . ', later bytes' => [$route, ['HTTP_RANGE' => 'bytes=10-19'], 206, 0];
      yield $name . ', last bytes' => [$route, ['HTTP_RANGE' => 'bytes=-10'], 206, 0];
      yield $name . ', beyond the end' => [$route, ['HTTP_RANGE' => 'bytes=999999999-'], 416, 0];
    }
  }

  /**
   * @param array<string, string> $headers
   */
  #[Test]
  #[DataProvider('partialRequests')]
  public function aPartialViewCountsOnlyFromTheFirstByte(string $route, array $headers, int $status, int $views): void {
    $imageId = $this->uploadImage($this->ownerToken, true);

    self::assertSame($status, $this->apiRequest('GET', $this->contentPath($route, $imageId), null, $headers));

    self::assertSame($views, $this->views($imageId));
  }

  #[Test]
  #[Group('sc-1690')]
  #[DataProvider('contentRoutes')]
  public function onlyARangeOfMoreThanTwoFirstBytesCounts(string $route): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $path = $this->contentPath($route, $imageId);

    foreach (['bytes=0-0' => 0, 'bytes=0-1' => 0, 'bytes=0-' => 1, 'bytes=0-2' => 2] as $range => $views) {
      self::assertSame(206, $this->apiRequest('GET', $path, null, ['HTTP_RANGE' => $range]), $range);
      self::assertSame($views, $this->views($imageId), $range);
    }
  }

  #[Test]
  #[DataProvider('contentRoutes')]
  public function aHeadRequestCountsNothing(string $route): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $path = $this->contentPath($route, $imageId);

    self::assertSame(200, $this->apiRequest('HEAD', $path));
    self::assertSame(200, $this->apiRequest('HEAD', $path, null, ['HTTP_RANGE' => 'bytes=0-9']));

    self::assertSame(0, $this->views($imageId));
  }

  #[Test]
  public function anyViewerOfAGuestOwnedImageCounts(): void {
    $imageId = $this->guestImage();
    $path = '/api/media/public/' . $imageId . '.png';

    self::assertSame(200, $this->apiRequest('GET', $path, $this->ownerToken));
    self::assertSame(200, $this->apiRequest('GET', $path));

    self::assertSame(2, $this->views($imageId));
  }

  #[Test]
  public function aDeniedContentRequestCountsNothing(): void {
    $imageId = $this->uploadImage($this->ownerToken, false);

    self::assertNotSame(200, $this->apiRequest('GET', '/api/media/public/' . $imageId . '.png', $this->nonOwnerToken));

    self::assertSame(0, $this->views($imageId));
  }

  #[Test]
  public function readingASharedCollectionCountsNoViewOnTheCollection(): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $collectionId = $this->sharedCollectionHolding($imageId);

    self::assertSame(200, $this->apiRequest('GET', '/api/collections/' . $collectionId, $this->nonOwnerToken));
    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/feeds/%s/items', $collectionId), $this->nonOwnerToken));

    self::assertSame(0, $this->views($collectionId));
  }

  #[Test]
  public function aMissingImageAnswersNotFoundAndCountsNothing(): void {
    self::assertSame(404, $this->apiRequest('GET', '/api/media/public/' . self::UNKNOWN_ID . '.png'));

    self::assertSame(0, $this->countRowsByColumn('media', 'uuid', self::UNKNOWN_ID));
  }
}
