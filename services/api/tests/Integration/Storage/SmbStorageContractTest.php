<?php

declare(strict_types=1);

namespace Tests\Integration\Storage;

use Icewind\SMB\BasicAuth;
use Icewind\SMB\Exception\NotFoundException;
use Icewind\SMB\IShare;
use Icewind\SMB\Native\NativeServer;
use Icewind\SMB\ServerFactory;
use Icewind\SMB\System;
use Icewind\SMB\Wrapped\Server;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Infrastructure\Encryption\EncryptionRegistry;
use Slink\Shared\Infrastructure\Encryption\EncryptionService;
use Slink\Shared\Infrastructure\FileSystem\Storage\AbstractStorage;
use Slink\Shared\Infrastructure\FileSystem\Storage\SmbStorage;
use Symfony\Component\HttpFoundation\File\File;

#[Group('storage-integration')]
final class SmbStorageContractTest extends StorageContractTestCase {
  private const int SMB_PORT = 445;

  #[\Override]
  protected static function backendName(): string {
    return 'SMB';
  }

  #[\Override]
  protected static function ensureClientToolingAvailable(): void {
    $system = new System();

    if (NativeServer::available($system) || Server::available($system)) {
      return;
    }

    StorageTestEnvironment::abort('No SMB client backend is available, install the smbclient binary or the php-smbclient extension.');
  }

  #[\Override]
  protected static function probeBackend(): bool {
    return StorageTestEnvironment::probeTcp(StorageTestEnvironment::smbHost(), self::SMB_PORT);
  }

  #[\Override]
  protected static function createStorage(): AbstractStorage {
    return new SmbStorage(self::smbConfigurationProvider(StorageTestEnvironment::smbWorkgroup()));
  }

  #[\Override]
  protected static function imageRoot(): string {
    return 'slink/images';
  }

  #[\Override]
  protected static function cacheRoot(): string {
    return 'slink/cache';
  }

  #[\Override]
  protected static function present(string $path): bool {
    try {
      self::share()->stat($path);

      return true;
    } catch (NotFoundException) {
      return false;
    }
  }

  #[Test]
  public function itPutsIntoAFreshUnpreparedNestedPrefix(): void {
    $freshImageDir = 'images-fresh-' . bin2hex(random_bytes(6));
    $storage = self::createStorageWithFileDir($freshImageDir);
    $images = $storage->store(Area::Files);

    self::assertFalse(
      self::present('slink/' . $freshImageDir),
      'precondition: the fresh nested prefix slink/' . $freshImageDir . ' must not exist before put',
    );

    $key = Key::of('fresh-prefix-' . bin2hex(random_bytes(4)), 'jpg');
    $imagePath = 'slink/' . $freshImageDir . '/' . $key->toString();

    try {
      $images->put($key, new File(self::sampleFixturePath()));

      self::assertTrue(
        self::present($imagePath),
        'put() must create the fresh nested prefix and store the file at ' . $imagePath,
      );
      self::assertSame(
        (string) file_get_contents(self::sampleFixturePath()),
        $images->read($key),
        'read() must return the exact fixture bytes stored under the fresh prefix',
      );
    } finally {
      try {
        $images->delete($key);
      } catch (\Throwable) {
      }
    }
  }

  #[Test]
  public function itStoresFilesWhenTheWorkgroupIsEmpty(): void {
    $images = new SmbStorage(self::smbConfigurationProvider(''))->store(Area::Files);
    $key = Key::of('empty-workgroup-' . bin2hex(random_bytes(4)), 'txt');

    try {
      $images->write($key, 'content');

      self::assertSame('content', $images->read($key));
    } finally {
      try {
        $images->delete($key);
      } catch (\Throwable) {
      }
    }
  }

  #[Test]
  public function itReadsALaterPartFromItsOffset(): void {
    $images = self::createStorage()->store(Area::Files);
    $key = Key::of('later-part-' . bin2hex(random_bytes(4)), 'bin');
    $content = random_bytes(3 * 1_048_576);
    $offset = 2 * 1_048_576;
    $length = 65_536;

    try {
      $images->write($key, $content);

      $stream = $images->stream($key);
      $output = fopen('php://temp', 'r+b');
      self::assertIsResource($output);

      $stream->seek($offset, $length);
      $stream->copyTo($output, $offset, $length);
      $stream->close();

      self::assertTrue(substr($content, $offset, $length) === stream_get_contents($output, offset: 0));
    } finally {
      try {
        $images->delete($key);
      } catch (\Throwable) {
      }
    }
  }

  #[Test]
  public function itFailsWhenTheFileEndsBeforeThePart(): void {
    $images = self::createStorage()->store(Area::Files);
    $key = Key::of('short-part-' . bin2hex(random_bytes(4)), 'bin');

    try {
      $images->write($key, random_bytes(4096));
      $stream = $images->stream($key);

      $this->expectException(\RuntimeException::class);

      $stream->seek(1024, 8192);
    } finally {
      try {
        $images->delete($key);
      } catch (\Throwable) {
      }
    }
  }

  private static function share(): IShare {
    $basicAuth = new BasicAuth(
      username: StorageTestEnvironment::smbUsername(),
      workgroup: StorageTestEnvironment::smbWorkgroup(),
      password: StorageTestEnvironment::smbPassword(),
    );

    return new ServerFactory()->createServer(StorageTestEnvironment::smbHost(), $basicAuth)->getShare(StorageTestEnvironment::smbShare());
  }

  private static function smbConfigurationProvider(string $workgroup): ConfigurationProviderInterface {
    EncryptionRegistry::setService(new EncryptionService('storage-integration-test-secret'));

    return self::createConfigurationProvider([
      'storage.adapter.smb.host' => StorageTestEnvironment::smbHost(),
      'storage.adapter.smb.share' => StorageTestEnvironment::smbShare(),
      'storage.adapter.smb.username' => StorageTestEnvironment::smbUsername(),
      'storage.adapter.smb.password' => StorageTestEnvironment::smbPassword(),
      'storage.adapter.smb.workgroup' => $workgroup,
    ]);
  }

  private static function createStorageWithFileDir(string $fileDir): SmbStorage {
    $storage = new SmbStorage(self::smbConfigurationProvider(StorageTestEnvironment::smbWorkgroup()));

    $fileDirProperty = new \ReflectionProperty(AbstractStorage::class, 'fileDir');
    $fileDirProperty->setValue($storage, $fileDir);

    return $storage;
  }

  private static function sampleFixturePath(): string {
    return \dirname(__DIR__, 2) . '/fixtures/test.jpg';
  }
}
