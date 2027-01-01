<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Application\Boot\Step;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Boot\BootContext;
use Slink\Shared\Application\Boot\Step\EngineInfoStep;
use Symfony\Component\Console\Application;
use Symfony\Component\Filesystem\Filesystem;

#[Group('sc-1021')]
final class EngineInfoStepTest extends TestCase {
  private string $directory;

  protected function setUp(): void {
    $this->directory = \sys_get_temp_dir() . '/slink-engine-step-' . \bin2hex(\random_bytes(6));
    \mkdir($this->directory);
  }

  protected function tearDown(): void {
    new Filesystem()->remove($this->directory);
  }

  /**
   * @return iterable<string, array{?string, list<array{string, string}>}>
   */
  public static function files(): iterable {
    yield 'version' => ["8.1.4\n", [['PHP', PHP_VERSION], ['FFmpeg', '8.1.4']]];
    yield 'empty' => ['', [['PHP', PHP_VERSION]]];
    yield 'missing' => [null, [['PHP', PHP_VERSION]]];
  }

  /**
   * @param list<array{string, string}> $rows
   */
  #[Test]
  #[DataProvider('files')]
  public function theFfmpegRowFollowsItsRuntimeFile(?string $contents, array $rows): void {
    if ($contents !== null) {
      \file_put_contents($this->directory . '/ffmpeg', $contents);
    }

    $result = new EngineInfoStep($this->directory)->run(new BootContext(new Application()));

    self::assertSame($rows, $result->settings);
  }
}
