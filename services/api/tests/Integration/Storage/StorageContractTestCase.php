<?php

declare(strict_types=1);

namespace Tests\Integration\Storage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Slink\Collection\Application\Service\CollectionArchiveWriter;
use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Infrastructure\Archive\ZipStream\ZipStreamPacker;
use Slink\Shared\Infrastructure\FileSystem\Storage\AbstractStorage;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use UI\Http\Rest\Response\MediaStreamResponse;

abstract class StorageContractTestCase extends TestCase {
  protected const int RANGE_LIMIT = 8_388_608;
  protected const int BEYOND_LIMIT = self::RANGE_LIMIT + 4096;
  private const int LARGE_SIZE = 3 * 1024 * 1024;

  private static ?AbstractStorage $storage = null;
  private static string $runPrefix = '';

  /**
   * @var list<Key>
   */
  private static array $uploadedKeys = [];

  abstract protected static function backendName(): string;

  abstract protected static function probeBackend(): bool;

  abstract protected static function createStorage(): AbstractStorage;

  abstract protected static function imageRoot(): string;

  abstract protected static function cacheRoot(): string;

  abstract protected static function present(string $path): bool;

  protected static function ensureClientToolingAvailable(): void {
  }

  protected static function openRangeLength(): int {
    return self::RANGE_LIMIT;
  }

  public static function setUpBeforeClass(): void {
    static::ensureClientToolingAvailable();
    self::ensureBackendReachable();

    self::$runPrefix = bin2hex(random_bytes(8));
    self::$uploadedKeys = [];
    self::$storage = static::createStorage();
  }

  public static function tearDownAfterClass(): void {
    if (self::$storage === null) {
      return;
    }

    $failures = [];

    foreach (self::$uploadedKeys as $key) {
      try {
        self::$storage->store(Area::Files)->delete($key);
      } catch (\Throwable $failure) {
        $failures[] = $failure;
      }
    }

    try {
      self::$storage->store(Area::Cache)->clear();
    } catch (\Throwable $failure) {
      $failures[] = $failure;
    }

    self::$storage = null;

    if ($failures !== []) {
      throw $failures[0];
    }
  }

  #[Test]
  public function itPutsAndReadsBackBinaryFixture(): void {
    $key = $this->uniqueKey('fixture', 'jpg');

    $this->putFixture($key);

    self::assertSame(
      self::fixtureBytes(),
      $this->files()->read($key),
      $this->describe('read must return the exact bytes put as ' . $key->toString()),
    );
  }

  #[Test]
  public function itKeepsImagesAndCacheAtTheirStoredLocations(): void {
    $image = $this->uniqueKey('layout-image', 'jpg');
    $cached = $this->uniqueKey('layout-cache', 'jpg');

    $this->putFixture($image);
    $this->cache()->write($cached, 'cached');

    self::assertTrue(
      static::present(self::join(static::imageRoot(), $image)),
      $this->describe('an image must be stored at ' . self::join(static::imageRoot(), $image)),
    );
    self::assertTrue(
      static::present(self::join(static::cacheRoot(), $cached)),
      $this->describe('a cache entry must be stored at ' . self::join(static::cacheRoot(), $cached)),
    );
  }

  #[Test]
  public function itWritesAndReadsBackRawContent(): void {
    $key = $this->uniqueKey('raw', 'txt');
    $content = 'storage contract content for run ' . self::$runPrefix;

    $this->files()->write($key, $content);
    self::$uploadedKeys[] = $key;

    self::assertSame(
      $content,
      $this->files()->read($key),
      $this->describe('read must return the exact content written to ' . $key->toString()),
    );
  }

  #[Test]
  public function itWritesAndReadsBackLargeMultiMegabyteContent(): void {
    $key = $this->uniqueKey('large', 'bin');
    $content = $this->deterministicBytes(3 * 1024 * 1024);

    $this->files()->write($key, $content);
    self::$uploadedKeys[] = $key;

    self::assertSame(
      $content,
      static::createStorage()->store(Area::Files)->read($key),
      $this->describe('a second storage instance must read back the exact ' . \strlen($content) . ' bytes written to ' . $key->toString()),
    );
  }

  #[Test]
  public function itReportsPresenceOnlyForStoredFiles(): void {
    $key = $this->uniqueKey('exists', 'txt');

    $this->files()->write($key, 'present');
    self::$uploadedKeys[] = $key;

    self::assertTrue(
      $this->files()->has($key),
      $this->describe('has must report true for stored key ' . $key->toString()),
    );
    self::assertFalse(
      $this->files()->has($this->uniqueKey('never-stored', 'txt')),
      $this->describe('has must report false for a key that was never stored'),
    );
  }

  #[Test]
  public function itDeletesPutFile(): void {
    $key = $this->uniqueKey('delete', 'jpg');

    $this->putFixture($key);

    self::assertTrue(
      $this->files()->has($key),
      $this->describe($key->toString() . ' must exist before deletion'),
    );

    $this->files()->delete($key);

    self::assertFalse(
      $this->files()->has($key),
      $this->describe('deleted file ' . $key->toString() . ' must no longer exist'),
    );
  }

  #[Test]
  public function itOverwritesExistingKeyWithNewContent(): void {
    $key = $this->uniqueKey('overwrite', 'txt');

    $this->files()->write($key, 'first content version, intentionally longer');
    self::$uploadedKeys[] = $key;

    $this->files()->write($key, 'second');

    self::assertSame(
      'second',
      $this->files()->read($key),
      $this->describe('overwriting ' . $key->toString() . ' must fully replace the previous content'),
    );
  }

  #[Test]
  public function itStreamsPutFileWithIdenticalBytes(): void {
    $key = $this->uniqueKey('stream', 'jpg');

    $this->putFixture($key);

    $stream = $this->files()->stream($key);

    self::assertSame(
      self::fixtureBytes(),
      stream_get_contents($stream->resource()),
      $this->describe('stream must yield the exact bytes put as ' . $key->toString()),
    );
  }

  #[Test]
  public function itStreamsWithTheStoredSize(): void {
    $key = $this->uniqueKey('sized', 'jpg');

    $this->putFixture($key);

    self::assertSame(
      \strlen(self::fixtureBytes()),
      $this->files()->stream($key)->size(),
      $this->describe('stream must know the size of ' . $key->toString()),
    );
  }

  /**
   * @return iterable<string, array{int, int}>
   */
  public static function slices(): iterable {
    yield 'first bytes' => [0, 100];
    yield 'bytes from the middle' => [1_500_000, 200_000];
    yield 'last bytes' => [self::LARGE_SIZE - 100, 100];
    yield 'whole file' => [0, self::LARGE_SIZE];
  }

  #[Test]
  #[DataProvider('slices')]
  public function itCopiesASliceOfAStoredFile(int $offset, int $length): void {
    $key = $this->uniqueKey('sliced', 'bin');
    $content = $this->deterministicBytes(self::LARGE_SIZE);
    $this->files()->write($key, $content);
    self::$uploadedKeys[] = $key;

    $stream = $this->files()->stream($key);
    $output = fopen('php://memory', 'w+b');
    self::assertIsResource($output);

    $copied = $stream->copyTo($output, $offset, $length);
    $stream->close();

    self::assertSame($length, $copied);
    self::assertTrue(
      substr($content, $offset, $length) === stream_get_contents($output, offset: 0),
      $this->describe(sprintf('bytes %d+%d of %s must match', $offset, $length, $key->toString())),
    );
  }

  #[Test]
  public function itAnswersAnOpenRangeAndResumesUntilTheFileChanges(): void {
    $key = $this->uniqueKey('resumed', 'bin');
    $content = $this->deterministicBytes(self::BEYOND_LIMIT);
    $this->files()->write($key, $content);
    self::$uploadedKeys[] = $key;
    $length = static::openRangeLength();

    [$status, $headers, $body] = $this->answer($key, ['Range' => 'bytes=0-']);
    $etag = (string) $headers->get('ETag');

    self::assertSame(206, $status);
    self::assertSame((string) $length, $headers->get('Content-Length'));
    self::assertSame(sprintf('bytes 0-%d/%d', $length - 1, self::BEYOND_LIMIT), $headers->get('Content-Range'));
    self::assertTrue(substr($content, 0, $length) === $body, $this->describe('the range must hold the stored bytes'));
    self::assertMatchesRegularExpression('/^"[^"]+"$/', $etag);

    $resume = ['Range' => 'bytes=100-199', 'If-Range' => $etag];
    [$status, $headers, $body] = $this->answer($key, $resume);

    self::assertSame(206, $status);
    self::assertSame($etag, $headers->get('ETag'));
    self::assertSame(substr($content, 100, 100), $body);

    $this->files()->write($key, 'changed');
    [$status, $headers, $body] = $this->answer($key, $resume);

    self::assertSame(200, $status);
    self::assertNotSame($etag, $headers->get('ETag'));
    self::assertSame('changed', $body);
  }

  #[Test]
  public function itCannotStreamAFileThatWasNeverStored(): void {
    $this->expectException(NotFoundException::class);

    $this->files()->stream($this->uniqueKey('never-streamed', 'jpg'));
  }

  #[Test]
  public function itFeedsACollectionArchive(): void {
    $key = $this->uniqueKey('archived', 'jpg');
    $this->putFixture($key);

    $storage = $this->createStub(StorageInterface::class);
    $storage->method('files')->willReturn($this->files());
    $archive = new CollectionArchive('Contract', [['fileName' => $key->toString(), 'size' => \strlen(self::fixtureBytes())]]);
    $output = fopen('php://memory', 'w+b');
    self::assertIsResource($output);

    $prepared = new CollectionArchiveWriter($storage, new ZipStreamPacker(), new NullLogger())->prepare($archive);
    $prepared->writeTo($output);
    $zip = (string) stream_get_contents($output, offset: 0);

    self::assertSame($prepared->getSize(), \strlen($zip), $this->describe('the archive must be complete'));
    self::assertTrue(str_contains($zip, self::fixtureBytes()), $this->describe('the archive must hold the stored bytes'));
  }

  #[Test]
  public function itWritesAndReadsCacheEntriesOnRemoteBackend(): void {
    $key = $this->uniqueKey('cached', 'txt');
    $content = 'cached content for run ' . self::$runPrefix;

    $this->cache()->write($key, $content);

    self::assertTrue(
      $this->cache()->has($key),
      $this->describe('has must report true after write for ' . $key->toString()),
    );
    self::assertSame(
      $content,
      $this->cache()->read($key),
      $this->describe('read must return the exact content cached as ' . $key->toString()),
    );
    self::assertNull(
      $this->cache()->read($this->uniqueKey('never-cached', 'txt')),
      $this->describe('read must return null for an entry that was never cached'),
    );
  }

  #[Test]
  public function itDeletesIndividualCacheEntryOnRemoteBackend(): void {
    $deleted = $this->uniqueKey('cache-delete', 'txt');
    $kept = $this->uniqueKey('cache-keep', 'txt');

    $this->cache()->write($deleted, 'cache entry to delete');
    $this->cache()->write($kept, 'cache entry to keep');

    $this->cache()->delete($deleted);

    self::assertFalse(
      $this->cache()->has($deleted),
      $this->describe('delete must remove cache entry ' . $deleted->toString()),
    );
    self::assertTrue(
      $this->cache()->has($kept),
      $this->describe('delete must not remove unrelated cache entry ' . $kept->toString()),
    );
  }

  #[Test]
  public function itPurgesImageCacheVariantsButKeepsOtherImageVariantsAndCollectionCover(): void {
    $key = $this->uniqueKey('variants', 'jpg');
    $other = $this->uniqueKey('other-variants', 'jpg');
    $variants = [$key->variant('w200'), $key->variant('w300-h300-crop'), $key->variant('w200', 'webp')];
    $survivors = [$other->variant('w200'), Key::of($key->stem(), 'avif')];

    $this->putFixture($key);
    $this->writeCacheEntries([...$variants, ...$survivors]);

    $this->cache()->purge($key);

    self::assertTrue(
      $this->files()->has($key),
      $this->describe('purge must not remove the original ' . $key->toString()),
    );
    self::assertSame(
      [],
      array_values(array_filter($variants, $this->cache()->has(...))),
      $this->describe('purge must remove every cache variant of ' . $key->toString()),
    );
    self::assertSame(
      $survivors,
      array_values(array_filter($survivors, $this->cache()->has(...))),
      $this->describe('purge must keep another image\'s variants and a collection cover sharing the stem'),
    );
  }

  #[Test]
  public function itClearsRemoteCacheEntries(): void {
    $first = $this->uniqueKey('clear-one', 'txt');
    $second = $this->uniqueKey('clear-two', 'txt');

    $this->cache()->write($first, 'one');
    $this->cache()->write($second, 'two');

    $this->cache()->clear();

    self::assertFalse(
      $this->cache()->has($first),
      $this->describe('clear must remove cache entry ' . $first->toString()),
    );
    self::assertFalse(
      $this->cache()->has($second),
      $this->describe('clear must remove cache entry ' . $second->toString()),
    );
  }

  /**
   * @param array<string, string> $headers
   * @return array{int, ResponseHeaderBag, string}
   */
  private function answer(Key $key, array $headers): array {
    $request = Request::create('/');
    $request->headers->add($headers);
    $response = MediaStreamResponse::fromItem(Item::fromStream($this->files()->stream($key), 'image/png'), $request)->prepare($request);

    ob_start();
    $response->sendContent();

    return [$response->getStatusCode(), $response->headers, (string) ob_get_clean()];
  }

  protected function storage(): AbstractStorage {
    if (self::$storage === null) {
      self::fail('Storage backend was not initialized for ' . static::backendName() . ' contract tests.');
    }

    return self::$storage;
  }

  protected function files(): StoreInterface {
    return $this->storage()->store(Area::Files);
  }

  protected function cache(): StoreInterface {
    return $this->storage()->store(Area::Cache);
  }

  protected static function join(string $root, Key $key): string {
    if ($root === '') {
      return $key->toString();
    }

    return $root . '/' . $key->toString();
  }

  protected function uniqueKey(string $label, string $extension): Key {
    return Key::of(sprintf('%s-%s', self::$runPrefix, $label), $extension);
  }

  protected function putFixture(Key $key): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'slink_contract_');
    copy(self::fixturePath(), $path);

    $this->files()->put($key, new File($path));
    self::$uploadedKeys[] = $key;

    if (is_file($path)) {
      unlink($path);
    }
  }

  /**
   * @param list<Key> $keys
   */
  protected function writeCacheEntries(array $keys): void {
    foreach ($keys as $key) {
      $this->cache()->write($key, 'cached ' . $key->toString());
    }
  }

  protected function describe(string $message): string {
    return sprintf('[run %s] %s', self::$runPrefix, $message);
  }

  /**
   * @param array<string, mixed> $config
   */
  protected static function createConfigurationProvider(array $config): ConfigurationProviderInterface {
    return new class($config) implements ConfigurationProviderInterface {
      /**
       * @param array<string, mixed> $config
       */
      public function __construct(private readonly array $config) {
      }

      public function get(string $key): mixed {
        return $this->config[$key] ?? null;
      }

      public function has(string $key): bool {
        return array_key_exists($key, $this->config);
      }

      /**
       * @return array<string, mixed>
       */
      public function all(): array {
        return $this->config;
      }
    };
  }

  private static function ensureBackendReachable(): void {
    if (static::probeBackend()) {
      return;
    }

    StorageTestEnvironment::abortBackendNotReachable(static::backendName());
  }

  protected function deterministicBytes(int $length): string {
    $pattern = '';

    for ($byte = 0; $byte < 256; $byte++) {
      $pattern .= \chr($byte);
    }

    return substr(str_repeat($pattern, intdiv($length, 256) + 1), 0, $length);
  }

  private static function fixturePath(): string {
    return \dirname(__DIR__, 2) . '/fixtures/test.jpg';
  }

  private static function fixtureBytes(): string {
    $bytes = file_get_contents(self::fixturePath());

    if ($bytes === false) {
      self::fail('Unable to read the binary fixture at ' . self::fixturePath());
    }

    return $bytes;
  }
}
