<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

trait ReadsArchives {
  /**
   * @return list<string>
   */
  private function archived(): array {
    $path = (string) \tempnam(\sys_get_temp_dir(), 'slink_archive_');
    \file_put_contents($path, $this->client->getInternalResponse()->getContent());
    \exec(\sprintf('unzip -Z1 %s', \escapeshellarg($path)), $names, $status);
    \unlink($path);
    self::assertSame(0, $status);

    return $names;
  }
}
