<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Video;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Slink\Media\Domain\Format\Alias;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Tests\Support\VideoFixtures;

trait PostsVideos {
  use ReadsAnswers;
  use VideoFixtures;

  private function postVideo(UploadedFile $file, string $token): int {
    $this->connection();
    $this->client->request('POST', '/api/media', [], ['file' => $file], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

    return $this->client->getResponse()->getStatusCode();
  }

  private function postInChunks(string $fixture, string $token): int {
    $bytes = $this->videoBytes($fixture);
    $this->connection();
    $status = $this->sendJson('POST', '/api/upload/chunked', $token, [
      'fileName' => $fixture,
      'totalSize' => \strlen($bytes),
      'mimeType' => self::mimeType($fixture),
    ]);

    if ($status !== 201) {
      return $status;
    }

    /** @var array{data: array{uploadId: string, token: string, chunkSize: int}} $payload */
    $payload = $this->responsePayload();
    $upload = $payload['data'];
    $chunks = \str_split($bytes, \max(1, $upload['chunkSize']));

    foreach ($chunks as $index => $chunk) {
      $status = $this->apiRequest(
        'PUT',
        \sprintf('/api/upload/chunked/%s/%d', $upload['uploadId'], $index),
        $token,
        [
          'CONTENT_TYPE' => 'application/octet-stream',
          'HTTP_X_UPLOAD_TOKEN' => $upload['token'],
          'HTTP_X_UPLOAD_COMPLETE' => $index === \count($chunks) - 1 ? 'true' : 'false',
        ],
        $chunk,
      );
    }

    return $status;
  }

  private function video(string $fixture): UploadedFile {
    return $this->uploadedVideo($fixture, self::mimeType($fixture));
  }

  private function storedVideo(string $fixture, string $token): string {
    $this->connection();

    return $this->uploadVideo($token, $this->video($fixture));
  }

  /**
   * @return list<string>
   */
  private function storedFiles(): array {
    $files = [];

    if (!\is_dir(self::$storage)) {
      return $files;
    }

    $found = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::$storage, \FilesystemIterator::SKIP_DOTS));

    foreach ($found as $file) {
      self::assertInstanceOf(\SplFileInfo::class, $file);
      $files[] = $file->getPathname();
    }

    \sort($files);

    return $files;
  }

  /**
   * @return list<string>
   */
  private function filesNamedAfter(string $id): array {
    $names = \array_map(\basename(...), $this->storedFiles());
    \sort($names);

    return \array_values(\array_filter($names, static fn (string $name): bool => \str_starts_with($name, $id)));
  }

  /**
   * @return array{files: list<string>, media: int, resources: int}
   */
  private function everythingStored(): array {
    return [
      'files' => $this->storedFiles(),
      'media' => (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM media'),
      'resources' => (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM resource'),
    ];
  }

  private function stores(): StorageInterface {
    $storage = static::getContainer()->get(StorageInterface::class);
    self::assertInstanceOf(StorageInterface::class, $storage);

    return $storage;
  }

  private function connection(): Connection {
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
    $entityManager->clear();

    return $entityManager->getConnection();
  }

  private static function mimeType(string $fixture): string {
    $format = Alias::find(VideoFormat::class, \pathinfo($fixture, PATHINFO_EXTENSION));
    self::assertNotNull($format, 'No video format is named like ' . $fixture);

    return $format->mimeTypes()[0];
  }
}
