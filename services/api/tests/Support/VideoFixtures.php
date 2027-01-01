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

  private function uniqueBytes(string $fixture): string {
    $bytes = $this->videoBytes($fixture);
    $encoder = \strpos($bytes, 'x264 - core');
    self::assertIsInt($encoder);

    return \substr_replace($bytes, \bin2hex(\random_bytes(8)), $encoder + 12, 16);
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
