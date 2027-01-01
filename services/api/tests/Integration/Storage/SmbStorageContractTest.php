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
use Slink\Shared\Infrastructure\FileSystem\Storage\SmbStorage;
use Slink\Shared\Infrastructure\FileSystem\Store\SmbStore;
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
  protected static function createStorage(): SmbStorage {
    return new SmbStorage(self::smbConfigurationProvider(StorageTestEnvironment::smbWorkgroup()));
  }

  #[\Override]
  protected static function mediaRoot(): string {
    return 'slink/media';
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
    $freshDir = 'media-fresh-' . bin2hex(random_bytes(6));
    $media = new SmbStore(self::share(), 'slink/' . $freshDir);

    self::assertFalse(
      self::present('slink/' . $freshDir),
      'precondition: the fresh nested prefix slink/' . $freshDir . ' must not exist before put',
    );

    $key = Key::of('fresh-prefix-' . bin2hex(random_bytes(4)), 'jpg');
    $mediaPath = 'slink/' . $freshDir . '/' . $key->toString();

    try {
      $media->put($key, new File(self::sampleFixturePath()));

      self::assertTrue(
        self::present($mediaPath),
        'put() must create the fresh nested prefix and store the file at ' . $mediaPath,
      );
      self::assertSame(
        (string) file_get_contents(self::sampleFixturePath()),
        $media->read($key),
        'read() must return the exact fixture bytes stored under the fresh prefix',
      );
    } finally {
      try {
        $media->delete($key);
      } catch (\Throwable) {
      }
    }
  }

  #[Test]
  public function itStoresFilesWhenTheWorkgroupIsEmpty(): void {
    $media = new SmbStorage(self::smbConfigurationProvider(''))->store(Area::Media);
    $key = Key::of('empty-workgroup-' . bin2hex(random_bytes(4)), 'txt');

    try {
      $media->write($key, 'content');

      self::assertSame('content', $media->read($key));
    } finally {
      try {
        $media->delete($key);
      } catch (\Throwable) {
      }
    }
  }

  #[Test]
  public function itReadsALaterPartFromItsOffset(): void {
    $media = self::createStorage()->store(Area::Media);
    $key = Key::of('later-part-' . bin2hex(random_bytes(4)), 'bin');
    $content = random_bytes(3 * 1_048_576);
    $offset = 2 * 1_048_576;
    $length = 65_536;

    try {
      $media->write($key, $content);

      $stream = $media->stream($key);
      $output = fopen('php://temp', 'r+b');
      self::assertIsResource($output);

      $stream->seek($offset, $length);
      $stream->copyTo($output, $offset, $length);
      $stream->close();

      self::assertTrue(substr($content, $offset, $length) === stream_get_contents($output, offset: 0));
    } finally {
      try {
        $media->delete($key);
      } catch (\Throwable) {
      }
    }
  }

  #[Test]
  public function itFailsWhenTheFileEndsBeforeThePart(): void {
    $media = self::createStorage()->store(Area::Media);
    $key = Key::of('short-part-' . bin2hex(random_bytes(4)), 'bin');

    try {
      $media->write($key, random_bytes(4096));
      $stream = $media->stream($key);

      $this->expectException(\RuntimeException::class);

      $stream->seek(1024, 8192);
    } finally {
      try {
        $media->delete($key);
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

  private static function sampleFixturePath(): string {
    return \dirname(__DIR__, 2) . '/fixtures/test.jpg';
  }
}
