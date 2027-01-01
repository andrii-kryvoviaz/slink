<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\FileSystem\Store;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\Exception\Storage\LocalStorageException;
use Slink\Shared\Infrastructure\FileSystem\Store\LocalStore;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\HttpFoundation\File\File;

final class LocalStoreTest extends TestCase {
  private string $testDir;
  private string $imagesDir;
  private string $cacheDir;
  private LocalStore $images;
  private LocalStore $cache;

  protected function setUp(): void {
    $this->testDir = sys_get_temp_dir() . '/slink_test_' . uniqid();
    $this->imagesDir = $this->testDir . '/slink/images';
    $this->cacheDir = $this->testDir . '/slink/cache';
    mkdir($this->testDir, 0755, true);

    $this->images = new LocalStore($this->imagesDir);
    $this->cache = new LocalStore($this->cacheDir);
  }

  protected function tearDown(): void {
    $this->recursiveRemoveDirectory($this->testDir);
  }

  private function recursiveRemoveDirectory(string $directory): void {
    if (!is_dir($directory)) {
      return;
    }

    $items = array_diff(scandir($directory) ?: [], ['.', '..']);

    foreach ($items as $item) {
      $path = $directory . '/' . $item;
      is_dir($path) ? $this->recursiveRemoveDirectory($path) : unlink($path);
    }

    rmdir($directory);
  }

  private function seed(string $directory, string $name, string $content = 'content'): string {
    if (!is_dir($directory)) {
      mkdir($directory, 0755, true);
    }

    $path = $directory . '/' . $name;
    file_put_contents($path, $content);

    return $path;
  }

  #[Test]
  public function itPutsFileUnderRootCreatingTheDirectory(): void {
    $source = $this->seed($this->testDir, 'upload.tmp', 'uploaded');

    $this->images->put(Key::parse('abc.jpg'), new File($source));

    $this->assertSame('uploaded', file_get_contents($this->imagesDir . '/abc.jpg'));
    $this->assertFileDoesNotExist($source);
  }

  #[Test]
  public function itWritesAndReadsContentCreatingTheDirectory(): void {
    $key = Key::parse('abc-w350.jpg');

    $this->cache->write($key, 'cached');

    $this->assertFileExists($this->cacheDir . '/abc-w350.jpg');
    $this->assertSame('cached', $this->cache->read($key));
    $this->assertTrue($this->cache->has($key));
  }

  #[Test]
  public function itReplacesAFileWithoutChangingWhatItsReadersSee(): void {
    $key = Key::parse('abc-w350.jpg');
    $path = $this->cacheDir . '/abc-w350.jpg';

    $this->cache->write($key, 'first');
    $rights = fileperms($path);
    $reader = fopen($path, 'rb');
    $this->assertNotFalse($reader);

    $this->cache->write($key, 'second');

    $this->assertSame('first', stream_get_contents($reader));
    fclose($reader);

    clearstatcache();
    $this->assertSame('second', $this->cache->read($key));
    $this->assertSame($rights, fileperms($path));
  }

  #[Test]
  public function itReadsNullForMissingFile(): void {
    $this->assertNull($this->images->read(Key::parse('missing.jpg')));
    $this->assertFalse($this->images->has(Key::parse('missing.jpg')));
  }

  #[Test]
  public function itDeletesFileAndIgnoresMissingOnes(): void {
    $path = $this->seed($this->imagesDir, 'test-image.jpg');

    $this->images->delete(Key::parse('test-image.jpg'));
    $this->images->delete(Key::parse('test-image.jpg'));

    $this->assertFileDoesNotExist($path);
  }

  #[Test]
  public function itReportsAFileThatCannotBeDeleted(): void {
    stream_wrapper_register('stuck', StuckFiles::class);

    try {
      $this->expectException(IOException::class);

      new LocalStore('stuck://images')->delete(Key::parse('test-image.jpg'));
    } finally {
      stream_wrapper_unregister('stuck');
    }
  }

  #[Test]
  public function itPurgesEveryVariantOfTheKey(): void {
    $variants = [
      'abc123-def456-w350-h350-crop.jpg',
      'abc123-def456-w500.jpg',
      'abc123-def456-q80.avif',
    ];

    foreach ($variants as $variant) {
      $this->seed($this->cacheDir, $variant);
    }

    $this->seed($this->cacheDir, 'other-image-w350.jpg');
    $this->seed($this->cacheDir, 'abc123-w350.jpg');

    $this->cache->purge(Key::parse('abc123-def456.jpg'));

    foreach ($variants as $variant) {
      $this->assertFileDoesNotExist($this->cacheDir . '/' . $variant);
    }

    $this->assertFileExists($this->cacheDir . '/other-image-w350.jpg');
    $this->assertFileExists($this->cacheDir . '/abc123-w350.jpg');
  }

  #[Test]
  public function itPurgesByStemForNamesWithoutExtension(): void {
    $this->seed($this->cacheDir, 'nodotname-w350.avif');
    $this->seed($this->cacheDir, 'other-w350.avif');

    $this->cache->purge(Key::parse('nodotname'));

    $this->assertFileDoesNotExist($this->cacheDir . '/nodotname-w350.avif');
    $this->assertFileExists($this->cacheDir . '/other-w350.avif');
  }

  #[Test]
  public function itPurgesAndClearsWithoutADirectory(): void {
    $this->cache->purge(Key::parse('test-image.jpg'));

    $this->assertSame(0, $this->cache->clear());
    $this->assertDirectoryDoesNotExist($this->cacheDir);
  }

  #[Test]
  public function itPurgesOnlyFiles(): void {
    $directory = $this->cacheDir . '/test-image-w350';
    mkdir($directory, 0755, true);
    $file = $this->seed($this->cacheDir, 'test-image-w500.jpg');

    $this->cache->purge(Key::parse('test-image.jpg'));

    $this->assertFileDoesNotExist($file);
    $this->assertDirectoryExists($directory);
  }

  #[Test]
  public function itClearsEveryFileAndReturnsTheCount(): void {
    $this->seed($this->cacheDir, 'a-w1.jpg');
    $this->seed($this->cacheDir, 'b-w1.jpg');
    mkdir($this->cacheDir . '/nested', 0755, true);
    $image = $this->seed($this->imagesDir, 'a.jpg');

    $this->assertSame(2, $this->cache->clear());
    $this->assertSame(0, $this->cache->clear());
    $this->assertDirectoryExists($this->cacheDir . '/nested');
    $this->assertFileExists($image);
  }

  #[Test]
  public function itStreamsRealFileWithoutCreatingTemporaryFile(): void {
    $path = $this->seed($this->imagesDir, 'local-copy.jpg', 'local content');

    $temporaryBefore = $this->countTemporaryCopies();

    $stream = $this->images->stream(Key::parse('local-copy.jpg'));
    $this->assertSame('local content', stream_get_contents($stream->resource()));
    $this->assertSame($temporaryBefore, $this->countTemporaryCopies());
    $this->assertFileExists($path);
  }

  #[Test]
  public function itClosesResourceWhenStreamIsDestroyed(): void {
    $this->seed($this->imagesDir, 'local-copy.jpg', 'local content');

    $stream = $this->images->stream(Key::parse('local-copy.jpg'));
    $resource = $stream->resource();

    unset($stream);

    $this->assertFalse(is_resource($resource));
  }

  #[Test]
  public function itThrowsWhenStreamingMissingFile(): void {
    $this->expectException(NotFoundException::class);

    $this->images->stream(Key::parse('missing.jpg'));
  }

  #[Test]
  public function itReadsSourceAsLocalPathForExistingFile(): void {
    $path = $this->seed($this->imagesDir, 'local-copy.jpg', 'local content');

    $source = $this->images->source(Key::parse('local-copy.jpg'));

    $this->assertTrue($source->hasLocalPath());
    $this->assertSame($path, $source->getLocalPath());
  }

  #[Test]
  public function itThrowsWhenReadingSourceForMissingFile(): void {
    $this->expectException(NotFoundException::class);

    $this->images->source(Key::parse('does-not-exist.jpg'));
  }

  #[Test]
  public function itResolvesBareNameWhenRootIsEmpty(): void {
    $previous = getcwd();
    chdir($this->testDir);

    try {
      $store = new LocalStore('');
      file_put_contents($this->testDir . '/bare.jpg', 'bare');

      $this->assertSame('bare', $store->read(Key::parse('bare.jpg')));
    } finally {
      chdir($previous ?: '/');
    }
  }

  #[Test]
  public function itThrowsWhenDirectoryCannotBeCreatedBecauseParentIsAFile(): void {
    $parent = $this->seed($this->testDir, 'regular-file');
    $store = new LocalStore($parent . '/child');

    $this->expectException(LocalStorageException::class);

    $store->write(Key::parse('abc.jpg'), 'content');
  }

  private function countTemporaryCopies(): int {
    $files = glob(sys_get_temp_dir() . '/slink_src_*');

    return $files === false ? 0 : count($files);
  }
}
