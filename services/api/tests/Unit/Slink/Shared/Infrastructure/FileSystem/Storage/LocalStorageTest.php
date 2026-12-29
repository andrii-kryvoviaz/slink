<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\FileSystem\Storage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\FileSystem\Storage\LocalStorage;

final class LocalStorageTest extends TestCase {
  private string $testDir;

  protected function setUp(): void {
    $this->testDir = sys_get_temp_dir() . '/slink_test_' . uniqid();
    mkdir($this->testDir, 0755, true);
  }

  protected function tearDown(): void {
    foreach (glob($this->testDir . '/slink/*/*') ?: [] as $file) {
      unlink($file);
    }

    foreach (glob($this->testDir . '/slink/*') ?: [] as $directory) {
      rmdir($directory);
    }

    @rmdir($this->testDir . '/slink');
    @rmdir($this->testDir);
  }

  #[Test]
  public function itStoresImagesUnderTheImagesDirectory(): void {
    $storage = new LocalStorage($this->configuration(fn (): string => $this->testDir));

    $storage->store(Area::Images)->write(Key::parse('abc.jpg'), 'image');

    $this->assertFileExists($this->testDir . '/slink/images/abc.jpg');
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

  private function configuration(callable $directory): ConfigurationProviderInterface {
    $configuration = $this->createStub(ConfigurationProviderInterface::class);
    $configuration->method('get')->willReturnCallback($directory);

    return $configuration;
  }
}
