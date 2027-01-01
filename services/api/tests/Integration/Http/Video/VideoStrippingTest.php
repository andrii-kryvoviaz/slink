<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-2346')]
final class VideoStrippingTest extends HttpTestCase {
  use FakesBinaries;
  use PostsVideos;

  private const string UNREADABLE = 'This video could not be read. It may be damaged or incomplete.';

  private const array MARKS = ['+48.1374+011.5755', 'SlinkMake', 'SlinkModel', 'Slink chapter'];

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();

    $this->token = $this->actor('owner');
  }

  #[Test]
  #[TestWith(['tagged.mp4', false])]
  #[TestWith(['tagged.mov', false])]
  #[TestWith(['tagged.webm', false])]
  #[TestWith(['tagged.mkv', false])]
  #[TestWith(['tagged.mp4', true])]
  public function aVideoIsStoredWithoutItsLocationAndDeviceData(string $fixture, bool $chunked): void {
    $original = $this->videoBytes($fixture);

    if ($chunked) {
      $id = $this->uploadedInChunks($fixture);
    } else {
      $id = $this->uploaded($fixture);
    }

    $stored = $this->storedBytes($id);
    $this->assertStripped($original, $stored);

    $record = $this->connection()->fetchAssociative('SELECT size, sha1_hash FROM media WHERE uuid = ?', [$id]);
    self::assertIsArray($record);
    self::assertIsNumeric($record['size']);
    self::assertSame([\strlen($stored), \sha1($stored)], [(int) $record['size'], $record['sha1_hash']]);
  }

  #[Test]
  #[TestWith(['Slink title'])]
  #[TestWith(['Slink subtitle'])]
  #[TestWith(['Slink attachment'])]
  public function anMkvIsStoredWithoutItsTitleSubtitlesAndAttachments(string $mark): void {
    self::assertStringContainsString($mark, $this->videoBytes('tagged.mkv'));

    self::assertStringNotContainsString($mark, $this->storedBytes($this->uploaded('tagged.mkv')));
  }

  #[Test]
  #[TestWith(['tagged.mp4', true])]
  #[TestWith(['tagged.mov', true])]
  #[TestWith(['tagged.webm', false])]
  #[TestWith(['tagged.mkv', false])]
  public function aStrippedVideoKeepsItsPictureAndSound(string $fixture, bool $rotated): void {
    $stripped = $this->uploaded($fixture);
    $strippedBytes = $this->storedBytes($stripped);
    self::assertNotSame($this->videoBytes($fixture), $strippedBytes);

    $this->stripByDefault(false);
    $kept = $this->uploaded($fixture);
    $keptBytes = $this->storedBytes($kept);

    $expected = $this->facts($kept);
    $actual = $this->facts($stripped);
    self::assertEqualsWithDelta($expected['duration'], $actual['duration'], 0.05);
    unset($expected['duration'], $actual['duration']);
    self::assertSame($expected, $actual);

    if ($rotated) {
      self::assertNotSame(0, $this->rotation($keptBytes));
    }

    self::assertSame($this->rotation($keptBytes), $this->rotation($strippedBytes));
    self::assertSame([0, ''], $this->execute($strippedBytes, 'ffmpeg -v error -i %s -f null - 2>&1'));

    $packets = 'ffmpeg -v error -i %s -map 0:v -map 0:a -c copy -f streamhash - 2>/dev/null';
    self::assertSame($this->execute($keptBytes, $packets), $this->execute($strippedBytes, $packets));
  }

  #[Test]
  #[TestWith([false, 'default', 'strip'])]
  #[TestWith([true, 'keep', 'default'])]
  public function aVideoIsStoredAsUploadedOnlyWhileStrippingIsOff(bool $server, string $off, string $on): void {
    $this->stripByDefault($server);
    $this->prefer($off);

    $id = $this->uploaded('tagged.mp4');

    self::assertSame($this->videoBytes('tagged.mp4'), $this->storedBytes($id));

    $this->prefer($on);

    $id = $this->uploaded('tagged.mov');

    $this->assertStripped($this->videoBytes('tagged.mov'), $this->storedBytes($id));
  }

  /**
   * @return iterable<string, array{?string}>
   */
  public static function failures(): iterable {
    yield 'exits with an error' => ['exit 1'];
    yield 'runs longer than the limit' => ['exec sleep 90'];
    yield 'cannot start' => [null];
  }

  #[Test]
  #[DataProvider('failures')]
  public function aVideoThatCannotBeRewrittenIsRefusedAndLeavesNothing(?string $failure): void {
    $directory = $this->binaryFolder();
    $marker = $directory . '/called';
    $path = (string) \getenv('PATH');
    $before = $this->everythingStored();
    $video = $this->video('tagged.mp4');

    if ($failure === null) {
      \symlink($this->binary('ffprobe'), $directory . '/ffprobe');
      $broken = $directory;
    } else {
      $this->fakeBinary($directory, 'ffmpeg', \sprintf(
        "#!/bin/sh\nfor argument in \"\$@\"; do\n  if [ \"\$argument\" = copy ]; then\n    : > '%s'\n    %s\n  fi\ndone\nexec '%s' \"\$@\"\n",
        $marker,
        $failure,
        $this->binary('ffmpeg'),
      ));
      $broken = $directory . PATH_SEPARATOR . $path;
    }

    try {
      $this->usePath($broken);
      $started = \microtime(true);
      $status = $this->postVideo($video, $this->token);
      $elapsed = \microtime(true) - $started;

      self::assertSame(422, $status, $this->answer());
      self::assertSame(self::UNREADABLE, $this->message());
      self::assertLessThan(80, $elapsed);
      self::assertSame($before, $this->everythingStored());

      if ($failure !== null) {
        self::assertFileExists($marker, 'The video was never rewritten.');
      }
    } finally {
      $this->usePath($path);
      $this->removeFolder($directory);
    }

    $this->uploaded('tagged.mp4');
  }

  private function uploaded(string $fixture): string {
    self::assertSame(201, $this->postVideo($this->video($fixture), $this->token), $this->answer());

    return $this->extractId($this->answer());
  }

  private function uploadedInChunks(string $fixture): string {
    self::assertSame(201, $this->postInChunks($fixture, $this->token), $this->answer());

    return $this->extractId($this->answer());
  }

  private function stripByDefault(bool $strip): void {
    $this->saveSettings('image', ['stripExifMetadata' => $strip, 'compressionQuality' => 80]);
  }

  private function prefer(string $preference): void {
    $status = $this->sendJson('PATCH', '/api/user/preferences', $this->token, ['image.stripExifMetadataOverride' => $preference]);
    self::assertContains($status, [200, 204], $this->answer());
  }

  private function assertStripped(string $original, string $stored): void {
    $before = $this->probe($original);
    self::assertNotSame([], $before['chapters'], 'The fixture has no chapter.');

    foreach (self::MARKS as $mark) {
      self::assertStringContainsString($mark, $original, 'The fixture does not carry ' . $mark);
      self::assertStringNotContainsString($mark, $stored);
    }

    $after = $this->probe($stored);
    $tags = \array_keys($after['format']['tags'] ?? []);

    foreach ($after['streams'] as $stream) {
      $tags = [...$tags, ...\array_keys($stream['tags'] ?? [])];
    }

    self::assertSame([], \array_values(\preg_grep('/location|make|model|creation_time/i', $tags) ?: []));
    self::assertSame([], $after['chapters']);
    self::assertSame(['video', 'audio'], \array_column($after['streams'], 'codec_type'));
  }

  /**
   * @return array{streams: list<array{codec_type: string, tags?: array<string, string>, side_data_list?: list<array{rotation?: int}>}>, chapters: list<mixed>, format: array{tags?: array<string, string>}}
   */
  private function probe(string $bytes): array {
    [$status, $output] = $this->execute($bytes, 'ffprobe -v error -show_format -show_streams -show_chapters -of json %s 2>/dev/null');
    self::assertSame(0, $status, 'ffprobe cannot read the file.');

    /** @var array{streams: list<array{codec_type: string, tags?: array<string, string>, side_data_list?: list<array{rotation?: int}>}>, chapters: list<mixed>, format: array{tags?: array<string, string>}} $probed */
    $probed = \json_decode($output, true, 512, JSON_THROW_ON_ERROR);

    return $probed;
  }

  private function rotation(string $bytes): int {
    return $this->probe($bytes)['streams'][0]['side_data_list'][0]['rotation'] ?? 0;
  }

  /**
   * @return array{int, string}
   */
  private function execute(string $bytes, string $command): array {
    $path = (string) \tempnam(\sys_get_temp_dir(), 'slink_probe_');
    \file_put_contents($path, $bytes);
    \exec(\sprintf($command, \escapeshellarg($path)), $lines, $status);
    \unlink($path);

    return [$status, \implode("\n", $lines)];
  }

  /**
   * @return array{type: mixed, mimeType: mixed, width: mixed, height: mixed, duration: float}
   */
  private function facts(string $id): array {
    $this->connection();
    self::assertSame(200, $this->apiRequest('GET', '/api/media/' . $id, $this->token), $this->answer());
    $resource = $this->responsePayload();
    $media = $resource['media'] ?? null;
    self::assertIsArray($media);
    self::assertIsNumeric($media['duration'] ?? null);

    return [
      'type' => $resource['type'] ?? null,
      'mimeType' => $media['mimeType'] ?? null,
      'width' => $media['width'] ?? null,
      'height' => $media['height'] ?? null,
      'duration' => (float) $media['duration'],
    ];
  }

  private function storedBytes(string $id): string {
    $name = $this->connection()->fetchOne('SELECT file_name FROM media WHERE uuid = ?', [$id]);
    self::assertIsString($name);

    $bytes = $this->stores()->media()->read(Key::parse($name));
    self::assertIsString($bytes);

    return $bytes;
  }

  private function binary(string $name): string {
    $path = \trim((string) \shell_exec('command -v ' . $name));
    self::assertNotSame('', $path, $name . ' is not installed.');

    return $path;
  }
}
