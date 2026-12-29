<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Store;

use Aws\Result;
use Aws\S3\BatchDelete;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\StreamWrapper;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\Exception\Storage\AmazonS3Exception;
use Symfony\Component\HttpFoundation\File\File;

final class S3Store extends AbstractStore {
  public function __construct(
    private readonly S3Client $client,
    private readonly string $bucket,
    string $root,
  ) {
    parent::__construct($root);
  }

  public function put(Key $key, File $file): void {
    $path = $file->getRealPath();

    if (!$path) {
      throw new AmazonS3Exception('Something went wrong while uploading the file');
    }

    $this->send('putObject', ['Key' => $this->resolve($key), 'SourceFile' => $path]);
  }

  public function write(Key $key, string $content): void {
    $this->send('putObject', ['Key' => $this->resolve($key), 'Body' => $content]);
  }

  public function read(Key $key): ?string {
    try {
      $result = $this->client->getObject(['Bucket' => $this->bucket, 'Key' => $this->resolve($key)]);

      return $result['Body']->getContents();
    } catch (\Exception) {
      return null;
    }
  }

  public function stream(Key $key): FileStream {
    return $this->open($key, live: true);
  }

  #[\Override]
  public function source(Key $key): FileSource {
    return FileSource::fromStream($this->open($key, live: false));
  }

  public function has(Key $key): bool {
    try {
      $this->client->headObject(['Bucket' => $this->bucket, 'Key' => $this->resolve($key)]);

      return true;
    } catch (\Exception) {
      return false;
    }
  }

  public function delete(Key $key): void {
    $this->send('deleteObject', ['Key' => $this->resolve($key)]);
  }

  public function purge(Key $key): void {
    $this->sweep($this->scope($key));
  }

  public function clear(): int {
    if ($this->root === '') {
      throw new \LogicException('An unscoped store cannot be cleared.');
    }

    return $this->sweep($this->root . '/');
  }

  private function open(Key $key, bool $live): FileStream {
    $result = $this->get($key, $live);
    $size = $result['ContentLength'] ?? $result['Body']->getSize();

    if ($size === null && $live) {
      return $this->open($key, live: false);
    }

    if ($size === null) {
      throw new AmazonS3Exception('The size of the file is unknown');
    }

    $reopen = null;

    if ($live) {
      $reopen = fn (int $offset): mixed => $this->resource($this->get($key, live: true, offset: $offset));
    }

    $version = null;

    if (isset($result['ETag'])) {
      $version = \trim((string) $result['ETag'], '"');
    }

    return new FileStream($this->resource($result), (int) $size, $reopen, version: $version);
  }

  /**
   * @return Result<int|string, mixed>
   */
  private function get(Key $key, bool $live, int $offset = 0): Result {
    $range = [];

    if ($offset > 0) {
      $range = ['Range' => \sprintf('bytes=%d-', $offset)];
    }

    try {
      return $this->client->getObject([
        'Bucket' => $this->bucket,
        'Key' => $this->resolve($key),
        '@http' => ['stream' => $live],
        ...$range,
      ]);
    } catch (\Exception) {
      throw new NotFoundException();
    }
  }

  /**
   * @param Result<int|string, mixed> $result
   * @return resource
   */
  private function resource(Result $result): mixed {
    $resource = StreamWrapper::getResource($result['Body']);

    if (!\is_resource($resource)) {
      throw new NotFoundException();
    }

    return $resource;
  }

  /**
   * @param array<string, mixed> $arguments
   */
  private function send(string $operation, array $arguments): void {
    try {
      $this->client->{$operation}(['Bucket' => $this->bucket, ...$arguments]);
    } catch (\Exception $e) {
      throw new AmazonS3Exception($e->getMessage());
    }
  }

  private function sweep(string $prefix): int {
    try {
      $objects = $this->objects($prefix);

      BatchDelete::fromIterator($this->client, $this->bucket, $objects)->delete();

      return $objects->getReturn();
    } catch (\Exception $e) {
      throw new AmazonS3Exception($e->getMessage());
    }
  }

  /**
   * @return \Generator<int, array{Key: string}, mixed, int>
   */
  private function objects(string $prefix): \Generator {
    $count = 0;
    $keys = $this->client->getPaginator('ListObjectsV2', ['Bucket' => $this->bucket, 'Prefix' => $prefix])->search('Contents[].Key');

    foreach ($keys as $key) {
      $count++;
      yield ['Key' => $key];
    }

    return $count;
  }
}
