<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\Service\UrlSignatureInterface;
use Tests\Integration\Http\DrivesQueues;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1026')]
final class PosterFormatTest extends HttpTestCase {
  use DrivesQueues;
  use PostsVideos;
  use ReadsPosters;

  private const array ROUTES = ['owner', 'public', 'collection'];
  private const array PICTURES = [
    'webp' => 'image/webp',
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'WEBP' => 'image/webp',
    'JPG' => 'image/jpeg',
  ];

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->ownerToken = $this->actor('owner');
    $this->nonOwnerToken = $this->actor('nonOwner');
  }

  #[Test]
  #[TestWith(['clip.mp4', 320, 180])]
  #[TestWith(['clip.webm', 240, 136])]
  #[TestWith(['clip.mov', 160, 120])]
  #[TestWith(['clip.mkv', 208, 160])]
  public function everyContainerHasItsPosterOnEveryRoute(string $fixture, int $width, int $height): void {
    $id = $this->publicVideo($fixture);
    $this->makePosters();

    foreach (self::ROUTES as $route) {
      $address = $this->address($route, $id);

      foreach (self::PICTURES as $extension => $mimeType) {
        [$status, $headers, $body] = $this->fetch($address . '.' . $extension, $this->viewer($route));
        $message = $route . ' ' . $extension;

        self::assertSame(200, $status, $message);
        self::assertSame($mimeType, $headers->get('Content-Type'), $message);
        $picture = VipsImage::newFromBuffer($body);
        self::assertSame([$width, $height], [$picture->width, $picture->height], $message);
      }
    }

    self::assertSame(0, (int) $this->resourceColumn($id, 'views'));
  }

  /**
   * @param list<string> $extensions
   */
  #[Test]
  #[TestWith(['clip.mp4', ['mp4', 'MP4', 'm4v', 'webm', 'mov', 'foo']])]
  #[TestWith(['clip.webm', ['webm', 'WEBM', 'mp4', 'mov', 'foo']])]
  #[TestWith(['clip.mov', ['mov', 'MOV', 'mp4', 'webm', 'foo']])]
  #[TestWith(['clip.mkv', ['mkv', 'MKV', 'mp4', 'webm', 'foo']])]
  public function everyOtherExtensionStreamsTheOriginalWithItsOwnType(string $fixture, array $extensions): void {
    $id = $this->publicVideo($fixture);
    $original = $this->stored($id, \pathinfo($fixture, PATHINFO_EXTENSION));

    foreach (self::ROUTES as $route) {
      $address = $this->address($route, $id);

      foreach ($extensions as $extension) {
        $path = $address . '.' . $extension . '?width=100';
        [$status, $headers, $body] = $this->fetch($path, $this->viewer($route));
        $message = $route . ' ' . $extension;

        self::assertSame(200, $status, $message);
        self::assertSame(self::mimeType($fixture), $headers->get('Content-Type'), $message);
        self::assertSame($original, $body, $message);

        [$status, $headers, $slice] = $this->fetch($path, $this->viewer($route), ['HTTP_RANGE' => 'bytes=0-99']);

        self::assertSame(206, $status, $message);
        self::assertSame(self::mimeType($fixture), $headers->get('Content-Type'), $message);
        self::assertSame(\substr($original, 0, 100), $slice, $message);
      }
    }
  }

  #[Test]
  public function aFilterIsAppliedToThePoster(): void {
    $path = \sprintf('/api/media/%s.png', $this->storedVideo('red.mp4', $this->ownerToken));
    $this->makePosters();

    self::assertGreaterThan(200, $this->spread($this->fetch($path, $this->ownerToken)[2]));

    [$status, $headers, $body] = $this->fetch($path . '?filter=noir', $this->ownerToken);

    self::assertSame(200, $status);
    self::assertSame('image/png', $headers->get('Content-Type'));
    self::assertLessThan(10, $this->spread($body));
  }

  #[Test]
  public function onlyTheOwnerShapesAPosterWithoutAShare(): void {
    $id = $this->storedVideo('red.mp4', $this->ownerToken);
    $this->makePosters();
    $path = \sprintf('/api/media/%s.webp?width=300', $id);
    $signature = static::getContainer()->get(UrlSignatureInterface::class);
    self::assertInstanceOf(UrlSignatureInterface::class, $signature);
    $tampered = $signature->sign($id, ['width' => 600]);

    [$status, , $body] = $this->fetch($path, $this->ownerToken);
    self::assertSame(200, $status);
    self::assertSame(300, VipsImage::newFromBuffer($body)->width);

    foreach ([$path, $path . '&s=', $path . '&s=' . $tampered] as $refused) {
      foreach ([$this->nonOwnerToken, null] as $token) {
        [$status, $headers] = $this->fetch($refused, $token);

        self::assertSame(404, $status, $refused);
        self::assertStringStartsNotWith('image/', (string) $headers->get('Content-Type'), $refused);
      }
    }
  }

  private function publicVideo(string $fixture): string {
    $this->connection();

    return $this->uploadVideo($this->ownerToken, $this->video($fixture), ['isPublic' => 'true']);
  }

  private function spread(string $bytes): float {
    $picture = VipsImage::newFromBuffer($bytes)->colourspace('srgb');

    return \abs($picture->extract_band(0)->avg() - $picture->extract_band(1)->avg());
  }
}
