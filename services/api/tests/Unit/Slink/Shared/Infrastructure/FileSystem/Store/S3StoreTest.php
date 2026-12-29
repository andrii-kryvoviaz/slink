<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\FileSystem\Store;

use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\Exception\Storage\AmazonS3Exception;
use Slink\Shared\Infrastructure\FileSystem\Store\S3Store;

final class S3StoreTest extends TestCase {
  private const int MOCK_HANDLER_CAPACITY = 8;
  private const string BUCKET = 'my-bucket';

  /** @var list<CommandInterface> */
  private array $commands = [];

  /** @var list<list<string>> */
  private array $listedPages = [];

  /** @var Result<int|string, mixed> */
  private Result $deleteResult;

  #[Test]
  public function itStreamsObjectBodyAsResourceWithoutTemporaryFile(): void {
    $bytes = 'remote s3 content';

    $store = $this->createStoreWithObjectBytes($bytes);

    $temporaryBefore = $this->countTemporaryCopies();

    $stream = $store->stream(Key::parse('object-image.jpg'));
    $resource = $stream->resource();
    $this->assertSame($bytes, stream_get_contents($resource));
    $this->assertSame($temporaryBefore, $this->countTemporaryCopies());
  }

  #[Test]
  public function itStreamsTheObjectWithoutDownloadingItFirst(): void {
    $store = $this->createStoreWithObjectBytes('remote s3 content');

    $store->stream(Key::parse('object-image.jpg'));

    $this->assertTrue($this->commands[0]['@http']['stream'] ?? false);
  }

  #[Test]
  public function itSizesTheStreamByTheObjectLength(): void {
    $store = $this->createStoreWithObjectBytes('remote s3 content');

    $this->assertSame(17, $store->stream(Key::parse('object-image.jpg'))->size());
  }

  #[Test]
  public function itAsksForALateSliceInsteadOfReadingEverythingBeforeIt(): void {
    $bytes = str_repeat('0123456789', 100);
    $stream = $this->createStoreWithObjectBytes($bytes)->stream(Key::parse('object-image.jpg'));

    $this->assertSame('56789', $this->slice($stream, 905, 5));
    $this->assertSame('01234', $this->slice($stream, 910, 5));
    $this->assertSame([null, 'bytes=905-'], array_map(static fn (CommandInterface $command): ?string => $command['Range'], $this->commands));
  }

  #[Test]
  public function itSizesAnObjectThatIsSentWithoutALength(): void {
    $store = $this->createStoreWithObjectBytes('remote s3 content', announced: false);

    $stream = $store->stream(Key::parse('object-image.jpg'));

    $this->assertSame(17, $stream->size());
    $this->assertSame('remote s3 content', $this->slice($stream, 0, 17));
  }

  #[Test]
  public function itDownloadsASourceBeforeItIsRead(): void {
    $store = $this->createStoreWithObjectBytes('remote s3 content');

    $store->source(Key::parse('object-image.jpg'));

    $this->assertFalse($this->commands[0]['@http']['stream'] ?? false);
  }

  #[Test]
  public function itReadsSourceAsStreamForObjectStorage(): void {
    $bytes = 'remote s3 content';

    $store = $this->createStoreWithObjectBytes($bytes);

    $source = $store->source(Key::parse('object-image.jpg'));

    $this->assertFalse($source->hasLocalPath());
    $this->assertSame($bytes, stream_get_contents($source->getStream()->resource()));
  }

  #[Test]
  public function itResolvesKeysUnderTheRoot(): void {
    $store = $this->createRecordingStore([], 'cache');

    $store->write(Key::parse('abc123-w350.jpg'), 'cached');

    $this->assertSame('cache/abc123-w350.jpg', $this->commands[0]['Key']);
  }

  #[Test]
  public function itResolvesKeysToBareNamesWhenRootIsEmpty(): void {
    $store = $this->createRecordingStore([], '');

    $store->write(Key::parse('abc123.jpg'), 'image');

    $this->assertSame('abc123.jpg', $this->commands[0]['Key']);
  }

  #[Test]
  public function itDeletesOnlyTheResolvedObject(): void {
    $store = $this->createRecordingStore([], '');

    $store->delete(Key::parse('img.jpg'));

    $this->assertSame(['DeleteObject'], $this->commandNames());
    $this->assertSame('img.jpg', $this->commands[0]['Key']);
  }

  #[Test]
  public function itPurgesByTheStemOfNamesWithoutExtension(): void {
    $store = $this->createRecordingStore([[]], 'cache');

    $store->purge(Key::parse('nodotname'));

    $this->assertSame('cache/nodotname-', $this->listingRequests()[0]['Prefix'] ?? null);
    $this->assertSame([], $this->deletedBatches());
  }

  #[Test]
  public function itPurgesVariantsAcrossAllListedPages(): void {
    $store = $this->createRecordingStore([['cache/img-w200.jpg', 'cache/img-w300-h300-crop.jpg'], ['cache/img-w200.webp']], 'cache');

    $store->purge(Key::parse('img.jpg'));

    $this->assertSame([
      ['Bucket' => self::BUCKET, 'Prefix' => 'cache/img-'],
      ['Bucket' => self::BUCKET, 'Prefix' => 'cache/img-', 'ContinuationToken' => '1'],
    ], $this->listingRequests());
    $this->assertSame([['cache/img-w200.jpg', 'cache/img-w300-h300-crop.jpg', 'cache/img-w200.webp']], $this->deletedBatches());
  }

  #[Test]
  public function itPurgesNothingWhenThereAreNoVariants(): void {
    $store = $this->createRecordingStore([[]], 'cache');

    $store->purge(Key::parse('img.jpg'));

    $this->assertSame(['ListObjectsV2'], $this->commandNames());
  }

  #[Test]
  public function itSplitsPurgeBatchesAtTheThousandKeyLimit(): void {
    $variants = array_map(static fn(int $index): string => sprintf('cache/img-w%d.jpg', $index), range(1, 1001));
    $store = $this->createRecordingStore([$variants], 'cache');

    $store->purge(Key::parse('img.jpg'));

    $this->assertSame([1000, 1], array_map(count(...), $this->deletedBatches()));
    $this->assertSame($variants, array_merge(...$this->deletedBatches()));
  }

  #[Test]
  public function itThrowsWhenDeleteObjectsReportsPerKeyErrors(): void {
    $store = $this->createRecordingStore(
      [['cache/img-w200.jpg']],
      'cache',
      new Result(['Errors' => [['Key' => 'cache/img-w200.jpg', 'Code' => 'AccessDenied', 'Message' => 'Access Denied']]]),
    );

    $this->expectException(AmazonS3Exception::class);
    $this->expectExceptionMessage('AccessDenied');

    $store->purge(Key::parse('img.jpg'));
  }

  #[Test]
  public function itClearsAcrossAllListedPagesAndReturnsSummedCount(): void {
    $store = $this->createRecordingStore([['cache/a.jpg', 'cache/b.jpg'], ['cache/c.jpg']], 'cache');

    $count = $store->clear();

    $this->assertSame(3, $count);
    $this->assertSame([
      ['Bucket' => self::BUCKET, 'Prefix' => 'cache/'],
      ['Bucket' => self::BUCKET, 'Prefix' => 'cache/', 'ContinuationToken' => '1'],
    ], $this->listingRequests());
    $this->assertSame([['cache/a.jpg', 'cache/b.jpg', 'cache/c.jpg']], $this->deletedBatches());
  }

  #[Test]
  public function itSkipsDeletionWhenListingIsEmpty(): void {
    $store = $this->createRecordingStore([[]], 'cache');

    $count = $store->clear();

    $this->assertSame(0, $count);
    $this->assertSame(['ListObjectsV2'], $this->commandNames());
  }

  #[Test]
  public function itRefusesToClearAnUnscopedStore(): void {
    $store = $this->createRecordingStore([[]], '');

    $this->expectException(\LogicException::class);

    $store->clear();
  }

  /**
   * @param list<list<string>> $listedPages
   * @param Result<int|string, mixed> $deleteResult
   */
  private function createRecordingStore(array $listedPages, string $root, Result $deleteResult = new Result([])): S3Store {
    $this->listedPages = $listedPages;
    $this->deleteResult = $deleteResult;

    return new S3Store($this->client(new MockHandler(array_fill(0, self::MOCK_HANDLER_CAPACITY, $this->respondTo(...)))), self::BUCKET, $root);
  }

  /**
   * @return Result<int|string, mixed>
   */
  private function listingResult(int $page): Result {
    $lastPage = count($this->listedPages) - 1;
    $listing = ['IsTruncated' => $page < $lastPage];

    if ($this->listedPages[$page] !== []) {
      $listing['Contents'] = array_map(static fn(string $key): array => ['Key' => $key], $this->listedPages[$page]);
    }

    if ($page < $lastPage) {
      $listing['NextContinuationToken'] = (string) ($page + 1);
    }

    return new Result($listing);
  }

  /**
   * @return Result<int|string, mixed>
   */
  private function respondTo(CommandInterface $command): Result {
    $this->commands[] = $command;

    if ($command->getName() === 'ListObjectsV2') {
      return $this->listingResult((int) ($command['ContinuationToken'] ?? 0));
    }

    return $this->deleteResult;
  }

  /**
   * @return list<string>
   */
  private function commandNames(): array {
    return array_map(static fn(CommandInterface $command): string => $command->getName(), $this->commands);
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function listingRequests(): array {
    $listingKeys = array_flip(['Bucket', 'Prefix', 'ContinuationToken']);

    return array_map(static fn(CommandInterface $command): array => array_intersect_key($command->toArray(), $listingKeys), $this->commandsNamed('ListObjectsV2'));
  }

  /**
   * @return list<list<string>>
   */
  private function deletedBatches(): array {
    return array_map(static fn(CommandInterface $command): array => array_column($command['Delete']['Objects'], 'Key'), $this->commandsNamed('DeleteObjects'));
  }

  /**
   * @return list<CommandInterface>
   */
  private function commandsNamed(string $name): array {
    return array_values(array_filter($this->commands, static fn(CommandInterface $command): bool => $command->getName() === $name));
  }

  private function client(MockHandler $handler): S3Client {
    return new S3Client([
      'region' => 'us-east-1',
      'version' => 'latest',
      'credentials' => ['key' => 'access-key', 'secret' => 'secret-key'],
      'handler' => $handler,
    ]);
  }

  private function createStoreWithObjectBytes(string $bytes, bool $announced = true): S3Store {
    $respond = function (CommandInterface $command) use ($bytes, $announced): Result {
      $this->commands[] = $command;
      $body = substr($bytes, (int) trim((string) $command['Range'], 'bytes=-'));
      $length = ['ContentLength' => strlen($body)];
      $stream = Utils::streamFor($body);

      if (!$announced) {
        $length = [];
      }

      if (!$announced && $command['@http']['stream']) {
        $stream = new PumpStream(static fn (int $size): string|false => $stream->eof() ? false : $stream->read($size));
      }

      return new Result(['Body' => $stream, ...$length]);
    };

    return new S3Store($this->client(new MockHandler(array_fill(0, self::MOCK_HANDLER_CAPACITY, $respond))), self::BUCKET, '');
  }

  private function slice(FileStream $stream, int $offset, int $length): string {
    $output = fopen('php://memory', 'w+b');
    $this->assertIsResource($output);
    $stream->copyTo($output, $offset, $length);

    return (string) stream_get_contents($output, offset: 0);
  }

  private function countTemporaryCopies(): int {
    $files = glob(sys_get_temp_dir() . '/slink_src_*');

    return $files === false ? 0 : count($files);
  }
}
