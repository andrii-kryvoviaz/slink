<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1691')]
final class VideoExternalUploadTest extends HttpTestCase {
  use SharesVideos;

  private string $apiKey = '';

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings([]);
    $this->bootOwner();
    $this->apiKey = $this->createApiKey($this->ownerToken)['key'];
  }

  #[Test]
  public function aVideoAnswersWithALinkToItselfAndALinkToItsPoster(): void {
    $this->enableAutoPublish($this->ownerToken);

    self::assertSame(201, $this->send(['file' => $this->uploadedVideo('red.mp4', 'video/mp4')]), $this->answer());
    $upload = $this->responsePayload();
    $this->makePosters();
    $id = $upload['id'] ?? null;
    $url = $upload['url'] ?? null;
    $thumbnail = $upload['thumbnailUrl'] ?? null;
    self::assertIsString($id);
    self::assertIsString($url);
    self::assertIsString($thumbnail);
    self::assertMatchesRegularExpression('#^v/[0-9A-Za-z]+$#', $url);
    self::assertMatchesRegularExpression('#^v/[0-9A-Za-z]+$#', $thumbnail);
    self::assertNotSame($url, $thumbnail);

    $original = \sprintf('/api/media/%s.mp4', $id);
    self::assertSame($original, $this->follow('/' . $url));
    $this->assertServes('video/mp4', $original);

    $poster = $this->follow('/' . $thumbnail);
    $picture = VipsImage::newFromBuffer($this->assertServes('image/webp', $poster));
    self::assertSame([300, 300], [$picture->width, $picture->height]);

    $this->unpublishShare($this->ownerToken, $this->shareBehind($url));

    $this->assertServes('image/webp', $poster);

    foreach ([$original, $original . '?' . (string) \parse_url($poster, PHP_URL_QUERY)] as $path) {
      self::assertSame(404, $this->ask('GET', $path), $path);
    }
  }

  #[Test]
  #[TestWith(['file'])]
  #[TestWith(['body'])]
  public function anUploadOverTheServerLimitNamesTheLimit(string $exceeding): void {
    $limits = [(string) \ini_get('upload_max_filesize'), (string) \ini_get('post_max_size')];
    \usort($limits, static fn (string $one, string $other): int => \ini_parse_quantity($one) <=> \ini_parse_quantity($other));
    $files = [];
    $server = [];

    if ($exceeding === 'file') {
      $files['file'] = new UploadedFile('', 'clip.mp4', 'video/mp4', \UPLOAD_ERR_INI_SIZE, true);
    } else {
      $server['CONTENT_TYPE'] = 'multipart/form-data; boundary=slink';
      $server['CONTENT_LENGTH'] = (string) (\ini_parse_quantity((string) \ini_get('post_max_size')) + 1);
    }

    self::assertSame(413, $this->send($files, $server), $this->answer());

    /** @var array{error: array{violations: list<array{property: string, message: string}>}} $payload */
    $payload = $this->responsePayload();
    self::assertSame('file', $payload['error']['violations'][0]['property']);
    self::assertSame(
      \sprintf('The file is too large. Allowed maximum size is %s.', $limits[0]),
      $payload['error']['violations'][0]['message'],
    );
  }

  /**
   * @param array<string, UploadedFile> $files
   * @param array<string, string> $server
   */
  private function send(array $files, array $server = []): int {
    $this->database();
    $this->client->request(
      'POST',
      '/api/external/upload',
      [],
      $files,
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->apiKey, ...$server],
    );

    return $this->client->getResponse()->getStatusCode();
  }

  private function shareBehind(string $link): string {
    self::assertSame(200, $this->ask('GET', '/api/shares', $this->ownerToken));
    /** @var array{data: list<array{shareId: string, shareUrl: string}>} $payload */
    $payload = $this->responsePayload();
    $shares = \array_column($payload['data'], 'shareId', 'shareUrl');
    self::assertArrayHasKey('http://localhost/' . $link, $shares);

    return $shares['http://localhost/' . $link];
  }
}
