<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Settings;

use Icewind\SMB\Exception\NotFoundException;
use Icewind\SMB\IServer;
use Icewind\SMB\IShare;
use PHPUnit\Framework\Attributes\Test;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Settings\Domain\ValueObject\Storage\SmbStorageSettings;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Infrastructure\FileSystem\Storage\SmbStorage;
use Slink\Storage\Infrastructure\Provider\SmbShareFactoryInterface;
use Slink\Storage\Infrastructure\Provider\SmbStorageUsageProvider;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Integration\Http\HttpTestCase;

final class SmbSettingsTest extends HttpTestCase {
  use ReloadsSettings;

  private string $path = '';

  #[\Override]
  protected function setUp(): void {
    parent::setUp();

    $this->path = (string) \getenv('PATH');

    $this->useEnv([
      'SMB_HOST' => 'env.local',
      'SMB_SHARE' => 'env-share',
      'SMB_USERNAME' => 'env-user',
      'SMB_PASSWORD' => 'env-password',
      'SMB_WORKGROUP' => 'ENV',
    ]);

    $this->saveSettings('storage', [
      'provider' => 'smb',
      'adapter' => [
        'local' => null,
        'smb' => [
          'host' => 'nas.local',
          'share' => 'media',
          'username' => 'owner',
          'password' => 'saved-password',
          'workgroup' => 'CORP',
        ],
        's3' => null,
      ],
    ]);

    $this->entityManager()->clear();
  }

  #[\Override]
  protected function tearDown(): void {
    \putenv('PATH=' . $this->path);

    parent::tearDown();
  }

  #[Test]
  public function savedSettingsReachTheStorage(): void {
    $this->installClient();

    $share = $this->share(new SmbStorage($this->configurationProvider()));
    /** @var IServer $server */
    $server = new \ReflectionProperty($share, 'server')->getValue($share);

    self::assertSame('nas.local', $server->getHost());
    self::assertSame('media', $share->getName());
    self::assertSame('owner', $server->getAuth()->getUsername());
    self::assertSame('saved-password', $server->getAuth()->getPassword());
    self::assertSame('CORP', $server->getAuth()->getWorkgroup());
  }

  #[Test]
  public function changedSettingsReachTheStorageAfterAReset(): void {
    $this->installClient();

    $storage = new SmbStorage($this->configurationProvider());
    self::assertSame('media', $this->share($storage)->getName());

    $storage->reset();
    $this->entityManager()->getConnection()->update('settings', ['value' => 'archive'], ['"key"' => 'storage.adapter.smb.share']);
    $this->entityManager()->clear();

    self::assertSame('archive', $this->share($storage)->getName());
  }

  #[Test]
  public function savedSettingsReachTheUsageProvider(): void {
    $share = $this->createStub(IShare::class);
    $share->method('stat')->willThrowException(new NotFoundException());

    $received = null;
    $factory = $this->createStub(SmbShareFactoryInterface::class);
    $factory->method('create')->willReturnCallback(
      static function (SmbStorageSettings $settings) use (&$received, $share): IShare {
        $received = $settings;

        return $share;
      },
    );

    new SmbStorageUsageProvider($this->configurationProvider(), $factory)->getUsage();

    self::assertInstanceOf(SmbStorageSettings::class, $received);
    self::assertSame('nas.local', $received->getHost());
    self::assertSame('media', $received->getShare());
    self::assertSame('owner', $received->getUsername());
    self::assertSame('saved-password', $received->getPassword());
    self::assertSame('CORP', $received->getWorkgroup());
  }

  private function share(SmbStorage $storage): IShare {
    $store = $storage->store(Area::Images);

    /** @var IShare $share */
    $share = new \ReflectionProperty($store, 'share')->getValue($store);

    return $share;
  }

  private function installClient(): void {
    $directory = self::$storage . '/bin';

    new Filesystem()->symlink(PHP_BINARY, $directory . '/smbclient');
    \putenv('PATH=' . $directory . ':' . $this->path);
  }

  private function configurationProvider(): ConfigurationProviderInterface {
    /** @var ConfigurationProviderInterface $provider */
    $provider = static::getContainer()->get(ConfigurationProviderInterface::class);

    return $provider;
  }
}
