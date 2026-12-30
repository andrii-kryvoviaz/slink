<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Integration\Http\DrivesQueues;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1023')]
#[RunTestsInSeparateProcesses]
final class PosterFailureTest extends HttpTestCase {
  use DrivesQueues;
  use PostsVideos;

  private static string $temporary = '';

  private string $token = '';

  public static function setUpBeforeClass(): void {
    self::$temporary = (\getenv('TMPDIR') ?: '/tmp') . '/slink-poster-' . \bin2hex(\random_bytes(8));
    \mkdir(self::$temporary);
    \putenv('TMPDIR=' . self::$temporary);
    $_ENV['TMPDIR'] = self::$temporary;
    $_SERVER['TMPDIR'] = self::$temporary;

    parent::setUpBeforeClass();
  }

  protected function setUp(): void {
    parent::setUp();

    self::assertSame(\realpath(self::$temporary), \realpath(\sys_get_temp_dir()), 'The temporary folder is not private.');
    $this->token = $this->actor('owner');
  }

  protected function tearDown(): void {
    parent::tearDown();
    new Filesystem()->remove(self::$temporary);
  }

  #[Test]
  public function aRejectedDuplicateLeavesNoSecondPosterAndNoTemporaryFile(): void {
    $id = $this->storedVideo('clip.mp4', $this->token);
    $this->makePosters();
    self::assertSame([$id . '.mp4', $id . '.webp'], $this->filesNamedAfter($id));
    $stored = $this->storedFiles();
    $again = $this->video('clip.mp4');
    $temporary = $this->temporaryFiles();

    self::assertSame(400, $this->postVideo($again, $this->token), $this->answer());

    self::assertStringContainsString($id, $this->answer());
    self::assertSame($stored, $this->storedFiles());
    self::assertSame([], \array_values(\array_diff($this->temporaryFiles(), $temporary)));
  }

  #[Test]
  public function aFailureWhileSavingRemovesBothFilesAndLeavesNoTemporaryFile(): void {
    $earlier = $this->storedVideo('clip.webm', $this->token);
    $this->makePosters();
    self::assertSame([$earlier . '.webm', $earlier . '.webp'], $this->filesNamedAfter($earlier));
    $stored = $this->storedFiles();
    $file = $this->video('clip.mp4');
    $temporary = $this->temporaryFiles();
    $this->connection()->executeStatement(
      "CREATE TRIGGER stuck_video BEFORE INSERT ON media BEGIN SELECT RAISE(ABORT, 'injected video save failure'); END",
    );

    try {
      self::assertSame(500, $this->postVideo($file, $this->token), $this->answer());
    } finally {
      $this->connection()->executeStatement('DROP TRIGGER stuck_video');
    }

    self::assertSame($stored, $this->storedFiles());
    self::assertSame([], \array_values(\array_diff($this->temporaryFiles(), $temporary)));
  }

  /**
   * @return list<string>
   */
  private function temporaryFiles(): array {
    $found = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator(self::$temporary, \FilesystemIterator::SKIP_DOTS),
      \RecursiveIteratorIterator::SELF_FIRST,
    );
    $paths = [];

    foreach ($found as $entry) {
      self::assertInstanceOf(\SplFileInfo::class, $entry);
      $paths[] = $entry->getPathname();
    }

    \sort($paths);

    return $paths;
  }
}
