<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1022')]
final class VideoUploadTest extends HttpTestCase {
  use FakesBinaries;
  use PostsVideos;

  private const string UNREADABLE = 'This video could not be read. It may be damaged or incomplete.';

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();

    $this->token = $this->actor('owner');
  }

  /**
   * @return iterable<string, array{string, string, int, int, float}>
   */
  public static function videos(): iterable {
    yield 'mp4 with sound' => ['clip.mp4', 'video/mp4', 320, 180, 1.5];
    yield 'webm' => ['clip.webm', 'video/webm', 240, 136, 2.0];
    yield 'mov' => ['clip.mov', 'video/quicktime', 160, 120, 1.2];
    yield 'm4v' => ['clip.m4v', 'video/mp4', 192, 108, 2.0];
    yield 'mkv' => ['clip.mkv', 'video/x-matroska', 208, 160, 2.0];
    yield 'rotated by 90' => ['rotated90.mp4', 'video/mp4', 360, 640, 1.0];
    yield 'rotated by 270' => ['rotated270.mp4', 'video/mp4', 360, 640, 1.0];
    yield 'webm without a duration in its header' => ['headerless.webm', 'video/webm', 160, 120, 1.0];
  }

  #[Test]
  #[DataProvider('videos')]
  public function aVideoIsStoredWithItsProbedFacts(string $fixture, string $mimeType, int $width, int $height, float $duration): void {
    $status = $this->postVideo($this->uploadedVideo($fixture, $mimeType), $this->token);

    self::assertSame(201, $status, $this->answer());
    $this->assertStoredVideo($this->extractId($this->answer()), $mimeType, $width, $height, $duration);
  }

  #[Test]
  #[TestWith([true])]
  #[TestWith([false])]
  public function anM4vIsStoredAndServedAsAnMp4(bool $strip): void {
    $this->saveSettings('image', ['stripExifMetadata' => $strip, 'compressionQuality' => 80]);

    $id = $this->uploadVideo($this->token, $this->uploadedVideo('clip.m4v', 'video/x-m4v'));

    self::assertSame([$id . '.mp4'], $this->filesNamedAfter($id));
    $this->assertStoredVideo($id, 'video/mp4', 192, 108, 2.0);
    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/media/%s.mp4', $id), $this->token));
    self::assertSame('video/mp4', $this->client->getResponse()->headers->get('Content-Type'));
    self::assertSame(!$strip, $this->client->getInternalResponse()->getContent() === $this->videoBytes('clip.m4v'));
  }

  #[Test]
  public function aVideoSentInChunksIsStoredWithItsProbedFacts(): void {
    $status = $this->postInChunks('clip.mp4', $this->token);

    self::assertSame(201, $status, $this->answer());
    $this->assertStoredVideo($this->extractId($this->answer()), 'video/mp4', 320, 180, 1.5);
  }

  #[Test]
  #[TestWith(['damaged.mp4', self::UNREADABLE])]
  #[TestWith(['sound.mp4', 'This file has no video stream.'])]
  public function aFileWithoutAReadableVideoIsRefusedAndLeavesNothing(string $fixture, string $message): void {
    $before = $this->everythingStored();

    $status = $this->postVideo($this->uploadedVideo($fixture, 'video/mp4'), $this->token);

    self::assertSame(422, $status, $this->answer());
    self::assertSame($message, $this->message());
    self::assertSame($before, $this->everythingStored());
  }

  #[Test]
  public function aVideoWithoutASizeIsRefusedAndLeavesNothing(): void {
    $this->saveSettings('image', ['stripExifMetadata' => false, 'compressionQuality' => 80]);
    $before = $this->everythingStored();

    $status = $this->postVideo($this->uploadedBytes($this->sizeless('clip.mp4'), 'clip.mp4', 'video/mp4'), $this->token);

    self::assertSame(422, $status, $this->answer());
    self::assertSame(self::UNREADABLE, $this->message());
    self::assertSame($before, $this->everythingStored());
  }

  #[Test]
  public function aPlaylistNamedAsAVideoIsRefusedWithoutBeingFollowed(): void {
    $server = \stream_socket_server('tcp://127.0.0.1:0');
    self::assertIsResource($server);
    $playlist = \sprintf(
      "#EXTM3U\n#EXT-X-TARGETDURATION:1\n#EXTINF:1.0,\nhttp://%s/segment.ts\n#EXT-X-ENDLIST\n",
      (string) \stream_socket_get_name($server, false),
    );
    $before = $this->everythingStored();

    $status = $this->postVideo($this->uploadedBytes($playlist, 'playlist.mp4', 'video/mp4'), $this->token);

    self::assertSame(422, $status, $this->answer());
    self::assertMatchesRegularExpression('/^The mime type "[^"]+" is not supported\./', $this->message());
    self::assertSame($before, $this->everythingStored());
    self::assertFalse(@\stream_socket_accept($server, 0), 'The playlist was followed over the network.');
    \fclose($server);
    self::assertSame(201, $this->postVideo($this->uploadedBytes($this->videoBytes('clip.mp4'), 'playlist.mp4', 'video/mp4'), $this->token), $this->answer());
  }

  #[Test]
  public function aProbeThatDoesNotFinishIsStoppedAndTheUploadIsRefused(): void {
    $directory = $this->binaryFolder();
    $pidFile = $directory . '/pid';
    $this->fakeBinary($directory, 'ffprobe', "#!/bin/sh\necho $$ > '" . $pidFile . "'\nexec sleep 90\n");
    $path = (string) \getenv('PATH');
    $this->usePath($directory . PATH_SEPARATOR . $path);
    $before = $this->everythingStored();
    $pid = 0;

    try {
      $started = \microtime(true);
      $status = $this->postVideo($this->uploadedVideo('clip.mp4', 'video/mp4'), $this->token);
      $elapsed = \microtime(true) - $started;
      $pid = (int) @\file_get_contents($pidFile);

      self::assertSame(422, $status, $this->answer());
      self::assertSame(self::UNREADABLE, $this->message());
      self::assertGreaterThan(0, $pid, 'The probe was never started.');
      self::assertLessThan(60, $elapsed);
      self::assertFalse(\posix_kill($pid, 0), 'The probe is still running.');
      self::assertSame($before, $this->everythingStored());
    } finally {
      $this->usePath($path);

      if ($pid > 0 && \posix_kill($pid, 0)) {
        \posix_kill($pid, 9);
      }

      $this->removeFolder($directory);
    }
  }

  #[Test]
  public function theUploadChartCountsAVideoBesideAnImage(): void {
    $this->uploadImage($this->token, false);
    self::assertSame(201, $this->postVideo($this->uploadedVideo('clip.mp4', 'video/mp4'), $this->token), $this->answer());
    $admin = $this->bootAdmin();

    self::assertSame(200, $this->sendJson('GET', '/api/analytics/media', $admin), $this->answer());
    $points = $this->responsePayload()['data'] ?? null;
    self::assertIsArray($points);
    self::assertSame(2, \array_sum(\array_column($points, 'count')));
  }

  #[Test]
  public function aVideoFormatThatIsNotAllowedIsRefusedInOneRequestAndInChunks(): void {
    $this->saveSettings('media', ['maxSize' => '5M', 'allowedVideoFormats' => 'mp4']);
    $refusal = 'The mime type "video/webm" is not supported.';

    self::assertSame(422, $this->postVideo($this->uploadedVideo('clip.webm', 'video/webm'), $this->token), $this->answer());
    self::assertStringStartsWith($refusal, $this->message());

    self::assertSame(422, $this->postInChunks('clip.webm', $this->token), $this->answer());
    self::assertStringStartsWith($refusal, $this->message());

    self::assertSame(201, $this->postVideo($this->uploadedVideo('clip.mp4', 'video/mp4'), $this->token), $this->answer());
    $this->uploadImage($this->token, false);
  }

  private function sizeless(string $fixture): string {
    $bytes = $this->videoBytes($fixture);
    $entry = \strpos($bytes, "avc1\0\0\0\0\0\0\0\1");
    self::assertIsInt($entry);

    return \substr_replace(\substr_replace($bytes, 'zz01', $entry, 4), "\0\0\0\0", $entry + 28, 4);
  }

  private function assertStoredVideo(string $id, string $mimeType, int $width, int $height, float $duration): void {
    $this->connection();

    self::assertSame(200, $this->apiRequest('GET', '/api/media/' . $id, $this->token), $this->answer());
    $detail = $this->responsePayload();
    self::assertSame(200, $this->apiRequest('GET', '/api/media', $this->token), $this->answer());
    /** @var list<array<string, mixed>> $rows */
    $rows = $this->responsePayload()['data'];
    $listed = \array_column($rows, null, 'id')[$id] ?? [];

    foreach (['detail' => $detail, 'listing' => $listed] as $source => $resource) {
      self::assertSame('video', $resource['type'] ?? null, $source);
      $media = $resource['media'] ?? null;
      self::assertIsArray($media, $source);
      self::assertSame(
        [$mimeType, $width, $height],
        [$media['mimeType'] ?? null, $media['width'] ?? null, $media['height'] ?? null],
        $source,
      );
      self::assertIsNumeric($media['duration'] ?? null, $source);
      self::assertEqualsWithDelta($duration, $media['duration'], 0.1, $source);
    }
  }
}
