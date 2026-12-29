<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\HttpFoundation\File\UploadedFile;

trait VideoFixtures {
  private function videoBytes(string $fixture): string {
    $bytes = \file_get_contents(Sample::path($fixture));
    self::assertIsString($bytes);

    return $bytes;
  }

  private function uploadedVideo(string $fixture, string $mimeType): UploadedFile {
    return $this->uploadedBytes($this->videoBytes($fixture), $fixture, $mimeType);
  }

  private function uploadedBytes(string $bytes, string $name, string $mimeType): UploadedFile {
    $path = (string) \tempnam(\sys_get_temp_dir(), 'slink_video_');
    \file_put_contents($path, $bytes);

    return new UploadedFile($path, $name, $mimeType, null, true);
  }
}
