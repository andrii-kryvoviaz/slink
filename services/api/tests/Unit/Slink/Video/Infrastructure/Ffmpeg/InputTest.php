<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Video\Infrastructure\Ffmpeg;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Video\Infrastructure\Ffmpeg\Input;

#[Group('sc-2346')]
final class InputTest extends TestCase {
  private string $path = '';

  protected function setUp(): void {
    $this->path = (string) \tempnam(\sys_get_temp_dir(), 'slink_input_');
  }

  protected function tearDown(): void {
    \unlink($this->path);
  }

  /**
   * @param int<0, max> $bytes
   */
  #[Test]
  #[TestWith([1024 ** 2, 60])]
  #[TestWith([10 * 1024 ** 3, 512])]
  public function aLargeFileGetsMoreTime(int $bytes, int $seconds): void {
    $file = \fopen($this->path, 'r+');
    self::assertIsResource($file);
    \ftruncate($file, $bytes);
    \fclose($file);

    self::assertSame($seconds, Input::of($this->path)->timeout());
  }
}
