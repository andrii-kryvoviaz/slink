<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Tests\Integration\Http\DrivesQueues;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1026')]
final class PosterServingTest extends HttpTestCase {
  use DrivesQueues;
  use PostsVideos;
  use ReadsPosters;

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->ownerToken = $this->actor('owner');
    $this->nonOwnerToken = $this->actor('nonOwner');
  }

  #[Test]
  public function theOwnerGetsThePosterInEveryImageFormatAndSize(): void {
    $id = $this->readyVideo('red.mp4');
    $path = '/api/media/' . $id;

    self::assertSame($this->stored($id, 'webp'), $this->fetch($path . '.webp', $this->ownerToken)[2]);

    $renditions = [
      ['.webp', 'image/webp', 640, 360],
      ['.webp?width=300', 'image/webp', 300, 169],
      ['.webp?crop=true&width=300&height=300', 'image/webp', 300, 300],
      ['.jpg', 'image/jpeg', 640, 360],
      ['.png', 'image/png', 640, 360],
    ];

    foreach ($renditions as [$suffix, $type, $width, $height]) {
      [$status, $headers, $body] = $this->fetch($path . $suffix, $this->ownerToken);

      self::assertSame(200, $status, $suffix);
      self::assertSame($type, $headers->get('Content-Type'), $suffix);
      $picture = VipsImage::newFromBuffer($body);
      self::assertSame($width, $picture->width, $suffix);
      self::assertEqualsWithDelta($height, $picture->height, 1, $suffix);
      self::assertGreaterThan(0.9, self::coverage($picture, self::RED), $suffix);
    }
  }

  #[Test]
  #[TestWith(['public'])]
  #[TestWith(['collection'])]
  public function aViewerGetsThePosterNoWiderThan1920(string $route): void {
    foreach (['wide.mp4' => [1920, 108], 'red.mp4' => [640, 360]] as $fixture => $size) {
      $path = $this->address($route, $this->readyVideo($fixture, $route === 'public'));

      [$status, $headers, $body] = $this->fetch($path . '.webp', $this->nonOwnerToken);

      self::assertSame(200, $status, $fixture);
      self::assertSame('image/webp', $headers->get('Content-Type'), $fixture);
      $picture = VipsImage::newFromBuffer($body);
      self::assertSame($size, [$picture->width, $picture->height], $fixture);
    }
  }

  #[Test]
  public function theThumbnailAndTheNotificationPreviewsAreSmallPosters(): void {
    $id = $this->readyVideo('red.mp4', true);
    $commentId = $this->postComment($this->nonOwnerToken, $id, 'question');
    $this->postComment($this->ownerToken, $id, 'answer', $commentId);

    $pictures = [
      'thumbnail' => [\sprintf('/api/media/public/%s/thumbnail', $id), null],
      'notification of the owner' => [$this->previewUrl('comment', $this->ownerToken), $this->ownerToken],
      'notification of the commenter' => [$this->previewUrl('comment_reply', $this->nonOwnerToken), $this->nonOwnerToken],
    ];

    foreach ($pictures as $name => [$path, $token]) {
      [$status, $headers, $body] = $this->fetch($path, $token);

      self::assertSame(200, $status, $name);
      self::assertSame('image/webp', $headers->get('Content-Type'), $name);
      $picture = VipsImage::newFromBuffer($body);
      self::assertSame([80, 80], [$picture->width, $picture->height], $name);
      self::assertGreaterThan(0.9, self::coverage($picture, self::RED), $name);
    }
  }

  #[Test]
  #[TestWith(['owner'])]
  #[TestWith(['public'])]
  #[TestWith(['collection'])]
  public function theStoredExtensionStreamsTheOriginalWholeAndAsARange(string $route): void {
    $id = $this->readyVideo('red.mp4', $route === 'public');
    $path = $this->address($route, $id) . '.mp4';
    $token = $this->viewer($route);
    $original = $this->stored($id, 'mp4');

    foreach ([$path, $path . '?width=300'] as $address) {
      [$status, $headers, $body] = $this->fetch($address, $token);

      self::assertSame(200, $status, $address);
      self::assertSame('video/mp4', $headers->get('Content-Type'), $address);
      self::assertSame($original, $body, $address);

      [$status, $headers, $slice] = $this->fetch($address, $token, ['HTTP_RANGE' => 'bytes=0-99']);

      self::assertSame(206, $status, $address);
      self::assertSame('video/mp4', $headers->get('Content-Type'), $address);
      self::assertSame('100', $headers->get('Content-Length'), $address);
      self::assertSame(\sprintf('bytes 0-99/%d', \strlen($original)), $headers->get('Content-Range'), $address);
      self::assertSame(\substr($original, 0, 100), $slice, $address);
    }
  }

  /**
   * @param list<string> $posters
   */
  #[Test]
  #[TestWith(['public', ['.webp', '.jpg', '/thumbnail']])]
  #[TestWith(['collection', ['.webp', '.jpg']])]
  public function posterRequestsCountNoViewAndAPlayCountsOne(string $route, array $posters): void {
    $id = $this->readyVideo('red.mp4', $route === 'public');
    $path = $this->address($route, $id);

    foreach ([...$posters, ...$posters] as $poster) {
      self::assertSame(200, $this->fetch($path . $poster, $this->nonOwnerToken)[0], $poster);
    }

    self::assertSame(0, (int) $this->resourceColumn($id, 'views'));

    self::assertSame(200, $this->fetch($path . '.mp4', $this->nonOwnerToken)[0]);

    self::assertSame(1, (int) $this->resourceColumn($id, 'views'));
  }

  /**
   * @param list<string> $pictures
   */
  #[Test]
  #[TestWith(['owner', ['.webp', '.jpg', '.png']])]
  #[TestWith(['public', ['.webp', '.jpg', '.png', '/thumbnail']])]
  #[TestWith(['collection', ['.webp', '.jpg', '.png']])]
  public function aVideoWithoutItsPosterStillStreamsItsOriginal(string $route, array $pictures): void {
    $id = $this->readyVideo('red.mp4', $route === 'public');
    $path = $this->address($route, $id);
    $token = $this->viewer($route);
    self::assertTrue($this->stores()->media()->has(Key::parse($id . '.webp')));
    $this->stores()->media()->delete(Key::parse($id . '.webp'));

    foreach ($pictures as $picture) {
      self::assertSame(404, $this->fetch($path . $picture, $token)[0], $picture);
    }

    [$status, $headers, $body] = $this->fetch($path . '.mp4', $token);

    self::assertSame(200, $status);
    self::assertSame('video/mp4', $headers->get('Content-Type'));
    self::assertSame($this->stored($id, 'mp4'), $body);
  }

  #[Test]
  public function aPrivateVideoIsNotFoundForAVisitorWithoutAccess(): void {
    $id = $this->readyVideo('red.mp4');
    $owned = '/api/media/' . $id;
    $public = '/api/media/public/' . $id;
    $collected = \sprintf('/api/media/collection/%s/items/%s', $this->collectionWith($id), $id);

    foreach ([$owned, $collected] as $path) {
      foreach (['.webp', '.mp4'] as $suffix) {
        self::assertSame(200, $this->fetch($path . $suffix, $this->ownerToken)[0], $path . $suffix);
      }
    }

    $hidden = [
      $owned . '.webp',
      $owned . '.mp4',
      $public . '.webp',
      $public . '.mp4',
      $public . '/thumbnail',
      $collected . '.webp',
      $collected . '.mp4',
    ];

    foreach (['nonOwner' => $this->nonOwnerToken, 'guest' => null] as $actor => $token) {
      foreach ($hidden as $path) {
        self::assertSame(404, $this->fetch($path, $token)[0], $actor . ' ' . $path);
      }
    }
  }

  #[Test]
  public function aCollectionOfVideosHasACoverDrawnFromTheirPosters(): void {
    $collectionId = $this->collectionWith($this->readyVideo('red.mp4'), $this->readyVideo('blue.mp4'));

    $cover = $this->cover($collectionId);

    self::assertGreaterThan(0.1, self::coverage($cover, self::RED));
    self::assertGreaterThan(0.1, self::coverage($cover, self::BLUE));
  }

  #[Test]
  public function aMixedCollectionCoverDrawsImagesAndPostersAlike(): void {
    $collectionId = $this->collectionWith($this->readyVideo('red.mp4'), $this->storedImage(640));

    $cover = $this->cover($collectionId);

    self::assertGreaterThan(0.1, self::coverage($cover, self::RED));
    self::assertGreaterThan(0.1, self::coverage($cover, self::GREEN));
  }

  #[Test]
  public function aMixedCollectionCoverDrawsItsFirstItemsByPosition(): void {
    $ids = [];

    for ($copy = 0; $copy < 5; $copy++) {
      $ids[] = $this->readyVideo('red.mp4', bytes: $this->uniqueBytes('red.mp4'));
    }

    $collectionId = $this->collectionWith(...$ids, ...[$this->storedImage(640), $this->storedImage(641)]);

    $cover = $this->cover($collectionId);

    self::assertGreaterThan(0.9, self::coverage($cover, self::RED));
    self::assertLessThan(0.01, self::coverage($cover, self::GREEN));
  }

  private function readyVideo(string $fixture, bool $isPublic = false, ?string $bytes = null): string {
    $fields = [];

    if ($isPublic) {
      $fields['isPublic'] = 'true';
    }

    $file = $this->uploadedBytes($bytes ?? $this->videoBytes($fixture), $fixture, 'video/mp4');

    $this->connection();
    $id = $this->uploadVideo($this->ownerToken, $file, $fields);
    $this->makePosters();

    return $id;
  }

  private function storedImage(int $width): string {
    $this->connection();
    $this->client->request('POST', '/api/media', [], ['image' => $this->greenImage($width)], ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken]);
    self::assertSame(201, $this->client->getResponse()->getStatusCode(), $this->answer());

    return $this->extractId($this->answer());
  }

  private function previewUrl(string $type, string $token): string {
    $this->connection();
    self::assertSame(200, $this->apiRequest('GET', '/api/notifications?type=' . $type, $token));
    /** @var array{data: list<array{reference: array{previewUrl: string|null}}>} $payload */
    $payload = $this->responsePayload();
    self::assertCount(1, $payload['data']);
    $url = $payload['data'][0]['reference']['previewUrl'];
    self::assertIsString($url);

    if (\str_starts_with($url, '/api/')) {
      return $url;
    }

    return '/api' . $url;
  }

  private function cover(string $collectionId): VipsImage {
    [$status, , $body] = $this->fetch(\sprintf('/api/collections/%s/cover', $collectionId), $this->ownerToken);
    self::assertSame(200, $status);

    return VipsImage::newFromBuffer($body);
  }
}
