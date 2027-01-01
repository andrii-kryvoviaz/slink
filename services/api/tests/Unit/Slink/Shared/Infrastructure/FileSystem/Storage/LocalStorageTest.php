<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\FileSystem\Storage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\Exception\Storage\LocalStorageException;
use Slink\Shared\Infrastructure\FileSystem\Storage\LocalStorage;
use Symfony\Component\Filesystem\Filesystem;

final class LocalStorageTest extends TestCase {
  private string $testDir;

  protected function setUp(): void {
    $this->testDir = sys_get_temp_dir() . '/slink_test_' . uniqid();
    mkdir($this->testDir, 0755, true);
  }

  protected function tearDown(): void {
    new Filesystem()->remove($this->testDir);
  }

  #[Test]
  public function itStoresMediaUnderTheMediaDirectory(): void {
    $storage = new LocalStorage($this->configuration(fn (): string => $this->testDir));

    $storage->store(Area::Media)->write(Key::parse('abc.jpg'), 'image');

    $this->assertFileExists($this->testDir . '/slink/media/abc.jpg');
  }

  #[Test]
  public function itStoresCacheUnderTheCacheDirectory(): void {
    $storage = new LocalStorage($this->configuration(fn (): string => $this->testDir));

    $storage->store(Area::Cache)->write(Key::parse('abc-w350.jpg'), 'cached');

    $this->assertFileExists($this->testDir . '/slink/cache/abc-w350.jpg');
  }

  #[Test]
  public function itAppliesConfigurationChangesOnReset(): void {
    $updatedDir = $this->testDir . '/updated';
    mkdir($updatedDir);
    $dir = $this->testDir;

    $storage = new LocalStorage($this->configuration(static function () use (&$dir): string {
      return $dir;
    }));

    $storage->store(Area::Cache);
    $storage->reset();
    $dir = $updatedDir;

    $storage->store(Area::Cache)->write(Key::parse('file.jpg'), 'cached');

    $this->assertFileExists($updatedDir . '/slink/cache/file.jpg');
    $this->assertFileDoesNotExist($this->testDir . '/slink/cache/file.jpg');

    unlink($updatedDir . '/slink/cache/file.jpg');
    rmdir($updatedDir . '/slink/cache');
    rmdir($updatedDir . '/slink');
    rmdir($updatedDir);
  }

  #[Test]
  public function itRenamesAFolderWithItsFiles(): void {
    $this->folder('images', 'old.jpg');

    $this->rename();

    $this->assertSame('old.jpg', file_get_contents($this->testDir . '/slink/media/old.jpg'));
    $this->assertFileDoesNotExist($this->testDir . '/slink/images');
  }

  #[Test]
  public function anEmptyTargetFolderIsReplaced(): void {
    $this->folder('images', 'old.jpg');
    $this->folder('media');

    $this->rename();

    $this->assertFileExists($this->testDir . '/slink/media/old.jpg');
    $this->assertFileDoesNotExist($this->testDir . '/slink/images');
  }

  #[Test]
  public function twoFoldersHoldingFilesStayUntouched(): void {
    $this->folder('images', 'old.jpg');
    $this->folder('media', 'new.jpg');

    $this->rename();

    $this->assertSame([$this->testDir . '/slink/images/old.jpg'], glob($this->testDir . '/slink/images/*'));
    $this->assertSame([$this->testDir . '/slink/media/new.jpg'], glob($this->testDir . '/slink/media/*'));
  }

  #[Test]
  public function aMissingSourceFolderChangesNothing(): void {
    $this->folder('media');

    $this->rename();

    $this->assertDirectoryExists($this->testDir . '/slink/media');
    $this->assertFileDoesNotExist($this->testDir . '/slink/images');
  }

  #[Test]
  public function aLinkedSourceFolderStaysALink(): void {
    $this->folder('media');
    symlink('media', $this->testDir . '/slink/images');

    $this->rename();

    $this->assertSame('media', readlink($this->testDir . '/slink/images'));
    $this->assertFalse(is_link($this->testDir . '/slink/media'));
  }

  #[Test]
  public function aLinkedTargetFolderStaysALink(): void {
    $this->folder('images', 'old.jpg');
    $this->folder('elsewhere');
    symlink('elsewhere', $this->testDir . '/slink/media');

    $this->rename();

    $this->assertSame('elsewhere', readlink($this->testDir . '/slink/media'));
    $this->assertFileExists($this->testDir . '/slink/images/old.jpg');
  }

  #[Test]
  public function aFolderThatCannotBeRenamedIsReportedAndKept(): void {
    if (posix_geteuid() === 0) {
      $this->markTestSkipped('root ignores the folder permissions');
    }

    $this->folder('images', 'old.jpg');
    chmod($this->testDir . '/slink', 0555);

    try {
      $this->rename();
      $this->fail('Expected the failed rename to be reported.');
    } catch (LocalStorageException $failure) {
      $this->assertStringContainsString($this->testDir . '/slink/images', $failure->getMessage());
      $this->assertStringContainsString('change the mount to "' . $this->testDir . '/slink/media"', $failure->getMessage());
    } finally {
      chmod($this->testDir . '/slink', 0755);
    }

    $this->assertFileExists($this->testDir . '/slink/images/old.jpg');
  }

  private function rename(): void {
    new LocalStorage($this->configuration(fn (): string => $this->testDir))->rename('slink/images', 'slink/media');
  }

  private function folder(string $name, string ...$files): void {
    mkdir($this->testDir . '/slink/' . $name, 0755, true);

    foreach ($files as $file) {
      file_put_contents($this->testDir . '/slink/' . $name . '/' . $file, $file);
    }
  }

  private function configuration(callable $directory): ConfigurationProviderInterface {
    $configuration = $this->createStub(ConfigurationProviderInterface::class);
    $configuration->method('get')->willReturnCallback($directory);

    return $configuration;
  }
}
