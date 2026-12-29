<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use Doctrine\ORM\EntityManagerInterface;
use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\Service\UrlSignatureInterface;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\ImageFormatFixtures;

#[Group('sc-1230')]
final class MediaContentRangeTest extends HttpTestCase {
  use ImageFormatFixtures;

  private const string HOSTILE_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 30" onload="alert(1)"><script>alert(2)</script><a href="javascript:alert(3)"><rect width="40" height="30" fill="#123456"/></a><rect x="1" y="1" width="10" height="10" fill="#654321"/></svg>';
  private const int WIDTH = 2000;
  private const int WIDTH_CAP = 1920;
  private const int LARGE_SIZE = 50 * 1024 * 1024;
  private const int LARGE_CHUNK = 1024 * 1024;
  private const int MEMORY_GROWTH = 8 * 1024 * 1024;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->createUser('range-owner@local.test', 'rangeowner', self::PASSWORD);
    $this->createUser('range-non-owner@local.test', 'rangenonowner', self::PASSWORD);
    $this->ownerToken = $this->login('rangeowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('rangenonowner', self::PASSWORD);
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function contentRoutes(): iterable {
    foreach (['/api/media/', '/api/image/'] as $prefix) {
      yield $prefix . '{id}' => [$prefix, 'original'];
      yield $prefix . 'public/{id}' => [$prefix, 'public'];
      yield $prefix . 'collection/{id}/items/{id}' => [$prefix, 'collection'];
    }
  }

  #[Test]
  #[DataProvider('contentRoutes')]
  public function everyContentRouteServesTheFullBodyAndItsSlices(string $prefix, string $route): void {
    $path = $prefix . $this->contentPath($route);

    [$status, $headers, $body] = $this->fetch('GET', $path);
    $size = \strlen($body);

    self::assertSame(200, $status);
    self::assertSame('bytes', $headers->get('Accept-Ranges'));
    self::assertSame((string) $size, $headers->get('Content-Length'));
    self::assertSame('image/png', $headers->get('Content-Type'));
    self::assertFalse($headers->has('Content-Range'));
    self::assertSame($route === 'original' ? self::WIDTH : self::WIDTH_CAP, VipsImage::newFromBuffer($body)->width);
    $cacheControl = $headers->get('Cache-Control');

    $slices = [
      'bytes=0-99' => [0, 100],
      'bytes=-100' => [$size - 100, 100],
      'bytes=100-' => [100, $size - 100],
      'bytes=100-199' => [100, 100],
    ];

    foreach ($slices as $range => [$start, $length]) {
      [$status, $headers, $slice] = $this->fetch('GET', $path, ['Range' => $range]);

      self::assertSame(206, $status, $range);
      self::assertSame(\sprintf('bytes %d-%d/%d', $start, $start + $length - 1, $size), $headers->get('Content-Range'), $range);
      self::assertSame((string) $length, $headers->get('Content-Length'), $range);
      self::assertSame('bytes', $headers->get('Accept-Ranges'), $range);
      self::assertSame('image/png', $headers->get('Content-Type'), $range);
      self::assertSame($cacheControl, $headers->get('Cache-Control'), $range);
      self::assertSame(\substr($body, $start, $length), $slice, $range);
    }
  }

  #[Test]
  #[DataProvider('contentRoutes')]
  public function everyContentRouteRefusesARangeBeyondTheEnd(string $prefix, string $route): void {
    $path = $prefix . $this->contentPath($route);
    $size = \strlen($this->fetch('GET', $path)[2]);

    foreach ([\sprintf('bytes=%d-', $size), 'bytes=-0'] as $range) {
      [$status, $headers, $body] = $this->fetch('GET', $path, ['Range' => $range]);

      self::assertSame(416, $status, $range);
      self::assertSame('bytes */' . $size, $headers->get('Content-Range'), $range);
      self::assertSame('', $body, $range);
    }
  }

  #[Test]
  #[DataProvider('contentRoutes')]
  public function everyContentRouteSendsTheFullBodyWhenTheRangeIsIgnored(string $prefix, string $route): void {
    $path = $prefix . $this->contentPath($route);
    $body = $this->fetch('GET', $path)[2];

    $ignored = [
      ['Range' => 'bytes=0-9,20-29'],
      ['Range' => 'bytes=50-10'],
      ['Range' => 'items=0-5'],
      ['Range' => 'bytes=0-99', 'If-Range' => '"validator"'],
    ];

    foreach ($ignored as $headers) {
      [$status, $answered, $served] = $this->fetch('GET', $path, $headers);
      $message = (string) \json_encode($headers);

      self::assertSame(200, $status, $message);
      self::assertFalse($answered->has('Content-Range'), $message);
      self::assertSame((string) \strlen($body), $answered->get('Content-Length'), $message);
      self::assertSame($body, $served, $message);
    }
  }

  #[Test]
  #[DataProvider('contentRoutes')]
  public function everyContentRouteAnswersHeadWithTheHeadersOfTheFullBody(string $prefix, string $route): void {
    $path = $prefix . $this->contentPath($route);
    [, $full] = $this->fetch('GET', $path);

    foreach ([[], ['Range' => 'bytes=0-99'], ['Range' => 'bytes=999999999-']] as $headers) {
      [$status, $answered, $body] = $this->fetch('HEAD', $path, $headers);

      self::assertSame(200, $status);
      self::assertSame('', $body);
      self::assertFalse($answered->has('Content-Range'));

      foreach (['Accept-Ranges', 'Content-Length', 'Content-Type', 'Cache-Control'] as $name) {
        self::assertNotNull($full->get($name), $name);
        self::assertSame($full->get($name), $answered->get($name), $name);
      }
    }
  }

  #[Test]
  public function aPlainRequestServesTheStoredBytes(): void {
    $imageId = $this->uploadWide();

    self::assertSame(
      $this->storage()->files()->read($this->key($imageId)),
      $this->fetch('GET', \sprintf('/api/media/%s.png', $imageId), token: $this->ownerToken)[2],
    );
  }

  #[Test]
  #[Group('sc-1690')]
  public function onlyAStoredOriginalResumesAndOnlyWhileItIsUnchanged(): void {
    $imageId = $this->uploadWide(true);
    $path = \sprintf('/api/media/%s.png', $imageId);
    $file = \sprintf('%s/slink/images/%s', self::$storage, $this->key($imageId)->toString());

    [, $headers, $body] = $this->fetch('GET', $path, token: $this->ownerToken);
    $first = (string) $headers->get('ETag');
    self::assertMatchesRegularExpression('/^"[^"]+"$/', $first);

    foreach ([['GET', []], ['HEAD', []], ['GET', ['Range' => 'bytes=10-19']]] as [$method, $request]) {
      self::assertSame($first, $this->fetch($method, $path, $request, $this->ownerToken)[1]->get('ETag'));
    }

    $this->assertResumes($path, $first, $body);

    foreach (['"validator"', 'W/' . $first, \gmdate('D, d M Y H:i:s \G\M\T', (int) \filemtime($file))] as $other) {
      $this->assertStartsOver($path, $other, $body, $first);
    }

    $modified = (int) \filemtime($file) - 60;
    \touch($file, $modified);
    $second = $this->fetch('GET', $path, token: $this->ownerToken)[1]->get('ETag');
    self::assertNotSame($first, $second);
    $this->assertStartsOver($path, $first, $body, $second);
    $this->assertResumes($path, (string) $second, $body);

    foreach (['/api/media/%s.png?width=300', '/api/media/%s.webp', '/api/media/public/%s.png'] as $transformed) {
      $transformed = \sprintf($transformed, $imageId);
      $answered = $this->fetch('GET', $transformed, token: $this->ownerToken)[2];
      self::assertNotSame($body, $answered, $transformed);
      $this->assertStartsOver($transformed, (string) $second, $answered, null);
    }

    $this->replaceStored($imageId, $body . 'longer');
    \touch($file, $modified);
    $third = $this->fetch('GET', $path, token: $this->ownerToken)[1]->get('ETag');
    self::assertNotSame($second, $third);
    $this->assertStartsOver($path, (string) $second, $body . 'longer', $third);
  }

  #[Test]
  public function aTransformedRequestHonoursRangesOnTheTransformedBytes(): void {
    $imageId = $this->uploadWide();
    self::assertSame(201, $this->apiRequest('POST', \sprintf('/api/media/%s/shares?width=300&format=webp', $imageId), $this->ownerToken));
    $this->publishShare($this->ownerToken, $this->extractId((string) $this->client->getResponse()->getContent()));
    $query = \http_build_query(['width' => 300, 's' => $this->signature()->sign($imageId, ['width' => 300])]);

    foreach (['/api/media/', '/api/image/'] as $prefix) {
      $path = \sprintf('%s%s.webp?%s', $prefix, $imageId, $query);
      [$status, $headers, $body] = $this->fetch('GET', $path);

      self::assertSame(200, $status);
      self::assertSame('image/webp', $headers->get('Content-Type'));
      self::assertSame(300, VipsImage::newFromBuffer($body)->width);

      [$status, $headers, $slice] = $this->fetch('GET', $path, ['Range' => 'bytes=10-59']);

      self::assertSame(206, $status);
      self::assertSame(\sprintf('bytes 10-59/%d', \strlen($body)), $headers->get('Content-Range'));
      self::assertSame(\substr($body, 10, 50), $slice);
    }
  }

  #[Test]
  public function anSvgIsSanitizedBeforeARangeIsCutFromIt(): void {
    $imageId = $this->upload('svg', $this->imageBytes('svg'));
    $this->replaceStored($imageId, self::HOSTILE_SVG);
    $path = \sprintf('/api/media/%s.svg', $imageId);

    [$status, , $sanitized] = $this->fetch('GET', $path, token: $this->ownerToken);

    self::assertSame(200, $status);
    self::assertStringContainsString('<svg', $sanitized);

    foreach (['<script', 'onload=', 'javascript:'] as $hostile) {
      self::assertStringNotContainsString($hostile, $sanitized);
    }

    [$status, $headers, $slice] = $this->fetch('GET', $path, ['Range' => 'bytes=0-99'], $this->ownerToken);

    self::assertSame(206, $status);
    self::assertSame(\sprintf('bytes 0-99/%d', \strlen($sanitized)), $headers->get('Content-Range'));
    self::assertSame(\substr($sanitized, 0, 100), $slice);
  }

  #[Test]
  public function aViewerWithoutAShareGetsOnlyTheCappedVersion(): void {
    $explored = $this->uploadWide(true);
    $this->addToExplore($this->ownerToken, $explored);
    $collected = $this->uploadWide();
    $collection = $this->sharedCollection($collected);

    foreach ([[], ['Range' => 'bytes=0-99']] as $headers) {
      foreach ([$explored, $collected] as $imageId) {
        [$status, $answered] = $this->fetch('GET', \sprintf('/api/media/%s.png', $imageId), $headers, $this->nonOwnerToken);

        self::assertSame(404, $status);
        self::assertFalse($answered->has('Content-Range'));
        self::assertFalse($answered->has('Accept-Ranges'));
      }
    }

    $capped = [
      \sprintf('/api/media/public/%s.png', $explored),
      \sprintf('/api/media/collection/%s/items/%s.png', $collection, $collected),
    ];

    foreach ($capped as $path) {
      [$status, , $body] = $this->fetch('GET', $path, token: $this->nonOwnerToken);

      self::assertSame(200, $status);
      self::assertSame(self::WIDTH_CAP, VipsImage::newFromBuffer($body)->width);
    }
  }

  #[Test]
  public function aPrivateImageOfASharedCollectionOpensOnlyThroughTheCollection(): void {
    $imageId = $this->uploadWide();
    $collection = $this->sharedCollection($imageId);

    foreach ([[], ['Range' => 'bytes=0-99']] as $headers) {
      foreach ([$this->ownerToken, $this->nonOwnerToken, null] as $token) {
        self::assertSame(404, $this->fetch('GET', \sprintf('/api/media/public/%s.png', $imageId), $headers, $token)[0]);
        self::assertContains(
          $this->fetch('GET', \sprintf('/api/media/collection/%s/items/%s.png', $collection, $imageId), $headers, $token)[0],
          [200, 206],
        );
      }
    }
  }

  #[Test]
  public function anOriginalMissingFromTheStorageIsNotFound(): void {
    $imageId = $this->uploadWide();
    $this->storage()->files()->delete($this->key($imageId));

    foreach (['GET', 'HEAD'] as $method) {
      self::assertSame(404, $this->fetch($method, \sprintf('/api/media/%s.png', $imageId), token: $this->ownerToken)[0]);
    }
  }

  #[Test]
  public function aLargeOriginalIsSentWithoutBeingHeldInMemory(): void {
    $imageId = $this->uploadWide();
    $path = $this->largeFile();
    $expected = \hash_file('xxh128', $path);
    $this->storage()->files()->put($this->key($imageId), new File($path));

    $request = Request::create(
      \sprintf('/api/media/%s.png', $imageId),
      server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken],
    );
    $size = 0;
    $hash = \hash_init('xxh128');

    \memory_reset_peak_usage();
    $baseline = \memory_get_usage();
    $response = self::$kernel?->handle($request);
    self::assertNotNull($response);

    \ob_start(static function (string $chunk) use (&$size, $hash): string {
      $size += \strlen($chunk);
      \hash_update($hash, $chunk);

      return '';
    }, 8192);

    try {
      $response->sendContent();
    } finally {
      \ob_end_flush();
    }

    $growth = \memory_get_peak_usage() - $baseline;
    $this->storage()->files()->delete($this->key($imageId));

    self::assertSame(200, $response->getStatusCode());
    self::assertSame(self::LARGE_SIZE, $size);
    self::assertSame($expected, \hash_final($hash));
    self::assertLessThan(self::MEMORY_GROWTH, $growth);
  }

  private function assertResumes(string $path, string $validator, string $body): void {
    [$status, $headers, $slice] = $this->fetch('GET', $path, ['Range' => 'bytes=10-19', 'If-Range' => $validator], $this->ownerToken);

    self::assertSame(206, $status);
    self::assertSame(\sprintf('bytes 10-19/%d', \strlen($body)), $headers->get('Content-Range'));
    self::assertSame(\substr($body, 10, 10), $slice);
  }

  private function assertStartsOver(string $path, string $validator, string $body, ?string $current): void {
    [$status, $headers, $served] = $this->fetch('GET', $path, ['Range' => 'bytes=10-19', 'If-Range' => $validator], $this->ownerToken);
    $message = $path . ' ' . $validator;

    self::assertSame(200, $status, $message);
    self::assertFalse($headers->has('Content-Range'), $message);
    self::assertSame($current, $headers->get('ETag'), $message);
    self::assertSame($body, $served, $message);
  }

  private function contentPath(string $route): string {
    if ($route === 'public') {
      return \sprintf('public/%s.png', $this->uploadWide(true));
    }

    $imageId = $this->uploadWide();

    if ($route === 'collection') {
      return \sprintf('collection/%s/items/%s.png', $this->sharedCollection($imageId), $imageId);
    }

    $this->publishShare($this->ownerToken, $this->createImageShare($this->ownerToken, $imageId));

    return $imageId . '.png';
  }

  private function sharedCollection(string $imageId): string {
    $collectionId = $this->createCollection($this->ownerToken);
    $this->addImageToCollection($this->ownerToken, $collectionId, $imageId);
    $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $collectionId));

    return $collectionId;
  }

  private function uploadWide(bool $isPublic = false): string {
    return $this->upload('png', VipsImage::gaussnoise(self::WIDTH, 20)->cast('uchar')->writeToBuffer('.png'), $isPublic);
  }

  private function upload(string $format, string $bytes, bool $isPublic = false): string {
    $this->client->request(
      'POST',
      '/api/media',
      $isPublic ? ['isPublic' => 'true'] : [],
      ['image' => $this->uploadedImage($format, $bytes)],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken],
    );

    $content = (string) $this->client->getResponse()->getContent();
    self::assertSame(201, $this->client->getResponse()->getStatusCode(), $content);

    return $this->extractId($content);
  }

  private function replaceStored(string $imageId, string $bytes): void {
    $this->storage()->files()->write($this->key($imageId), $bytes);
  }

  private function largeFile(): string {
    $path = (string) \tempnam(\sys_get_temp_dir(), 'slink_large_');
    $file = \fopen($path, 'wb');
    self::assertIsResource($file);

    for ($written = 0; $written < self::LARGE_SIZE; $written += self::LARGE_CHUNK) {
      \fwrite($file, \str_repeat(\chr($written >> 20), self::LARGE_CHUNK));
    }

    \fclose($file);

    return $path;
  }

  private function key(string $imageId): Key {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return Key::parse((string) $entityManager->getConnection()->fetchOne('SELECT file_name FROM media WHERE uuid = ?', [$imageId]));
  }

  private function storage(): StorageInterface {
    /** @var StorageInterface $storage */
    $storage = static::getContainer()->get(StorageInterface::class);

    return $storage;
  }

  private function signature(): UrlSignatureInterface {
    /** @var UrlSignatureInterface $signature */
    $signature = static::getContainer()->get(UrlSignatureInterface::class);

    return $signature;
  }

  /**
   * @param array<string, string> $headers
   * @return array{int, ResponseHeaderBag, string}
   */
  private function fetch(string $method, string $path, array $headers = [], ?string $token = null): array {
    $server = [];

    foreach ($headers as $name => $value) {
      $server['HTTP_' . \strtoupper(\str_replace('-', '_', $name))] = $value;
    }

    $status = $this->apiRequest($method, $path, $token, $server);

    return [$status, $this->client->getResponse()->headers, $this->client->getInternalResponse()->getContent()];
  }
}
