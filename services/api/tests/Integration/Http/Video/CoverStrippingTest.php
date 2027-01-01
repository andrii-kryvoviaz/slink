<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Symfony\Component\Process\Process;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-2346')]
final class CoverStrippingTest extends HttpTestCase {
  use PostsVideos;

  private const string MARK = 'SlinkCover';

  #[Test]
  public function aVideoIsStoredWithoutItsCoverPicture(): void {
    $token = $this->actor('owner');
    self::assertStringContainsString(self::MARK, $this->videoBytes('covered.mp4'));

    $id = $this->storedVideo('covered.mp4', $token);

    $name = $this->connection()->fetchOne('SELECT file_name FROM media WHERE uuid = ?', [$id]);
    self::assertIsString($name);
    $stored = $this->stores()->media()->read(Key::parse($name));
    self::assertIsString($stored);

    self::assertStringNotContainsString(self::MARK, $stored);
    self::assertSame(['video', 'audio'], $this->streams($stored));
  }

  /**
   * @return list<string>
   */
  private function streams(string $bytes): array {
    $path = (string) \tempnam(\sys_get_temp_dir(), 'slink_cover_');
    \file_put_contents($path, $bytes);

    $process = new Process(['ffprobe', '-v', 'error', '-show_entries', 'stream=codec_type', '-of', 'csv=p=0', $path]);
    $process->mustRun();
    \unlink($path);

    return \explode("\n", \trim($process->getOutput()));
  }
}
