<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Symfony\Component\Filesystem\Filesystem;

trait FakesFfprobe {
  private string $directory = '';
  private string $path = '';

  #[Before]
  protected function shadowPath(): void {
    $this->path = (string) \getenv('PATH');
    $this->directory = \sys_get_temp_dir() . '/slink_ffprobe_' . \bin2hex(\random_bytes(8));
    \mkdir($this->directory);
    \putenv('PATH=' . $this->directory . PATH_SEPARATOR . $this->path);
  }

  #[After]
  protected function restorePath(): void {
    \putenv('PATH=' . $this->path);
    new Filesystem()->remove($this->directory);
  }

  /**
   * @param list<array<string, mixed>> $streams
   */
  private function answer(array $streams, string $duration = '1.500000', string $packets = ':'): void {
    $this->install(\sprintf(
      <<<'SH'
      case "$*" in
        *'-select_streams V:0 -show_entries stream='*) cat <<'JSON'
      %s
      JSON
        ;;
        *'-show_entries format=duration '*) echo '%s' ;;
        *'-select_streams V:0 -show_entries packet='*) %s ;;
        *) exit 1 ;;
      esac
      SH,
      \json_encode(['streams' => $streams], JSON_THROW_ON_ERROR),
      $duration,
      $packets,
    ));
  }

  private function install(string $script): void {
    \file_put_contents($this->directory . '/ffprobe', "#!/bin/sh\n" . $script . "\n");
    \chmod($this->directory . '/ffprobe', 0755);
  }
}
