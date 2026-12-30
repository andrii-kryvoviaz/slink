<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1691')]
final class VideoShareTest extends HttpTestCase {
  use SharesVideos;

  private string $nonOwnerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->bootOwner();
    $this->nonOwnerToken = $this->actor('nonOwner');
  }

  #[Test]
  #[TestWith(['red.mp4', 'video/mp4', 'mp4'])]
  #[TestWith(['clip.webm', 'video/webm', 'webm'])]
  #[TestWith(['clip.mov', 'video/quicktime', 'mov'])]
  #[TestWith(['clip.m4v', 'video/x-m4v', 'mp4'])]
  #[TestWith(['clip.mkv', 'video/x-matroska', 'mkv'])]
  public function theLinkOfAPublishedShareLeadsAGuestToTheOriginal(string $fixture, string $mimeType, string $extension): void {
    $id = $this->video($fixture, $mimeType);
    $file = \sprintf('/api/media/%s.%s', $id, $extension);
    self::assertSame(404, $this->ask('POST', \sprintf('/api/media/%s/shares', $id), $this->nonOwnerToken));

    [$share, $link] = $this->shared($id);
    self::assertSame(404, $this->ask('GET', $link));
    self::assertSame(404, $this->ask('GET', $file));

    self::assertSame(204, $this->ask('PUT', \sprintf('/api/share/%s/publish', $share), $this->ownerToken));
    self::assertSame(\sprintf('http://localhost/media/%s.%s', $id, $extension), $this->target($link));

    self::assertSame(200, $this->ask('GET', $file, $this->ownerToken));
    $original = $this->client->getInternalResponse()->getContent();
    self::assertSame(200, $this->ask('GET', $file));
    self::assertStringStartsWith('video/', (string) $this->client->getResponse()->headers->get('Content-Type'));
    self::assertSame($original, $this->client->getInternalResponse()->getContent());

    self::assertSame(206, $this->ask('GET', $file, server: ['HTTP_RANGE' => 'bytes=0-99']));
    self::assertSame(\substr($original, 0, 100), $this->client->getInternalResponse()->getContent());
  }

  #[Test]
  public function aShareOfTheVideoOpensItsPosterInEveryImageFormat(): void {
    $id = $this->video();
    $poster = '/api/media/' . $id;
    self::assertSame(404, $this->ask('GET', $poster . '.webp'));

    $this->published($id);

    foreach (['webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'] as $extension => $contentType) {
      $picture = VipsImage::newFromBuffer($this->assertServes($contentType, $poster . '.' . $extension));
      self::assertSame([640, 360], [$picture->width, $picture->height], $extension);
    }
  }

  #[Test]
  public function aResizedPosterOpensOnlyWithTheSignatureOfAPublishedShare(): void {
    $id = $this->video();
    $this->published($id);
    [$share, $link] = $this->published($id, '?format=webp&width=300');
    \parse_str((string) \parse_url($this->target($link), PHP_URL_QUERY), $query);
    self::assertIsString($query['s'] ?? null);

    $resized = \sprintf('/api/media/%s.webp?width=300', $id);
    $signed = $resized . '&s=' . $query['s'];
    self::assertSame(300, VipsImage::newFromBuffer($this->assertServes('image/webp', $signed))->width);

    foreach ([$resized, $resized . '&s=' . \str_repeat('0', 64), \str_replace('width=300', 'width=301', $signed)] as $path) {
      self::assertSame(404, $this->ask('GET', $path), $path);
    }

    self::assertSame(204, $this->ask('PUT', \sprintf('/api/share/%s/unpublish', $share), $this->ownerToken));
    self::assertSame(404, $this->ask('GET', $signed));
  }

  #[Test]
  #[TestWith(['webp', 'image/webp', 'jpg'])]
  #[TestWith(['jpg', 'image/jpeg', 'webp'])]
  #[TestWith(['png', 'image/png', 'webp'])]
  public function aShareOfThePosterOpensNothingButThatPoster(string $format, string $contentType, string $other): void {
    $id = $this->video();
    $this->published($id, '?format=' . $format);

    $this->assertServes($contentType, \sprintf('/api/media/%s.%s', $id, $format));

    foreach (['.mp4', '.' . $other, ''] as $suffix) {
      self::assertSame(404, $this->ask('GET', '/api/media/' . $id . $suffix), $suffix);
    }
  }

  #[Test]
  #[TestWith([true, 404])]
  #[TestWith([false, 401])]
  public function aShareLetsAVisitorReadTheDetailsOfAPrivateVideo(bool $guestsMayView, int $withoutShare): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => $guestsMayView]);
    $id = $this->video(fields: ['description' => 'a harbour']);
    $details = '/api/media/' . $id;
    $size = \strlen($this->assertServes('video/mp4', $details . '.mp4', $this->ownerToken));
    $tag = $this->createTag($this->ownerToken, 'secret');
    self::assertContains($this->ask('POST', \sprintf('%s/tags/%s', $details, $tag), $this->ownerToken), [200, 201, 204], $this->answer());
    $this->addImageToCollection($this->ownerToken, $this->createCollection($this->ownerToken), $id);
    self::assertSame($withoutShare, $this->ask('GET', $details));

    $this->published($id);

    foreach (['guest' => null, 'nonOwner' => $this->nonOwnerToken] as $visitor => $token) {
      self::assertSame(200, $this->ask('GET', $details, $token), $visitor);
      $payload = $this->responsePayload();
      $media = $payload['media'] ?? null;
      self::assertIsArray($media, $visitor);

      self::assertSame(
        [$id, 'video', 'a harbour'],
        [$payload['id'] ?? null, $payload['type'] ?? null, $payload['description'] ?? null],
        $visitor,
      );
      self::assertEquals(['id' => $this->ownerId, 'displayName' => 'owneruser'], $payload['owner'] ?? null, $visitor);
      self::assertSame(
        [$id . '.mp4', 'video/mp4', 640, 360, $size],
        [$media['fileName'] ?? null, $media['mimeType'] ?? null, $media['width'] ?? null, $media['height'] ?? null, $media['size'] ?? null],
        $visitor,
      );
      self::assertIsNumeric($media['duration'] ?? null, $visitor);
      self::assertEqualsWithDelta(1.0, $media['duration'], 0.1, $visitor);
      self::assertArrayHasKey('url', $media, $visitor);
      self::assertNull($media['url'], $visitor);
      self::assertSame([], \array_values(\array_intersect(
        ['tags', 'collections', 'src', 'supportsResize', 'supportsFormatConversion', 'isAnimated'],
        \array_keys($payload),
      )), $visitor);
    }
  }

  #[Test]
  public function anUnpublishedOrExpiredShareRefusesAGuestEverything(): void {
    $clock = self::mockTime();
    $id = $this->video();
    [$share, $link] = $this->published($id);
    $this->assertGuestGets(200, $id);

    $this->unpublishShare($this->ownerToken, $share);
    $this->assertGuestGets(404, $id);
    self::assertSame(404, $this->ask('GET', $link));

    $this->publishShare($this->ownerToken, $share);
    $this->setShareExpiration($this->ownerToken, $share, $this->futureIso(1));
    $this->assertGuestGets(200, $id);
    $clock->sleep(2);

    $this->assertGuestGets(410, $id);
    self::assertSame(404, $this->ask('GET', $link));
    self::assertSame(404, $this->ask('GET', '/v/unknown'));
  }

  #[Test]
  public function onlyTheRightPasswordUnlocksTheOriginalThePosterAndTheDetails(): void {
    $id = $this->video();
    [$share] = $this->published($id);
    $this->setSharePassword($this->ownerToken, $share, self::SHARE_PASSWORD);
    $this->assertGuestGets(423, $id);

    $this->database();
    [$status, $cookies] = $this->unlockShare($share, 'Wrong' . self::SHARE_PASSWORD);
    self::assertNotSame(204, $status);
    $this->assertGuestGets(423, $id, $cookies);

    $this->database();
    [$status, $cookies] = $this->unlockShare($share, self::SHARE_PASSWORD);
    self::assertSame(204, $status);
    $this->assertGuestGets(200, $id, $cookies);
  }

  #[Test]
  public function aShareOpensForMembersOnlyWhenMediaSharesRequireSignIn(): void {
    $id = $this->video();
    $this->published($id);
    $this->assertGuestGets(200, $id);

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForMediaShares' => true]);

    $this->assertGuestGets(404, $id);

    foreach (self::resources($id) as $path) {
      self::assertSame(200, $this->ask('GET', $path, $this->nonOwnerToken), $path);
    }
  }

  #[Test]
  public function theListOfSharesShowsAVideoWithItsPosterAsPreview(): void {
    $id = $this->video();
    [, $link] = $this->published($id);

    foreach (['/api/shares', '/api/shares?type=video'] as $list) {
      self::assertSame(200, $this->ask('GET', $list, $this->ownerToken), $list);
      /** @var array{data: list<array{type: string, shareUrl: string, shareable: array<string, mixed>}>} $payload */
      $payload = $this->responsePayload();
      self::assertCount(1, $payload['data'], $list);
      [$listed] = $payload['data'];

      self::assertSame(['video', 'http://localhost' . $link], [$listed['type'], $listed['shareUrl']], $list);
      self::assertSame(
        ['id' => $id, 'name' => $id . '.mp4', 'format' => 'mp4', 'previewUrl' => \sprintf('/media/%s.webp', $id)],
        [
          'id' => $listed['shareable']['id'] ?? null,
          'name' => $listed['shareable']['name'] ?? null,
          'format' => $listed['shareable']['format'] ?? null,
          'previewUrl' => $listed['shareable']['previewUrl'] ?? null,
        ],
        $list,
      );
    }
  }

  /**
   * @param array<int, string> $cookies
   */
  private function assertGuestGets(int $status, string $id, array $cookies = []): void {
    foreach (self::resources($id) as $path) {
      $this->database();
      self::assertSame($status, $this->requestWithCookies('GET', $path, $cookies), $path);
    }
  }

  /**
   * @return list<string>
   */
  private static function resources(string $id): array {
    return ['/api/media/' . $id . '.mp4', '/api/media/' . $id . '.webp', '/api/media/' . $id];
  }
}
