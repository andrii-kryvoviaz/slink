<?php

declare(strict_types=1);

namespace Unit\Slink\Storage\Infrastructure\Provider;

use Icewind\SMB\Exception\AuthenticationException;
use Icewind\SMB\Exception\ConnectException;
use Icewind\SMB\Exception\ConnectionRefusedException;
use Icewind\SMB\Exception\NotFoundException;
use Icewind\SMB\IShare;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Infrastructure\Encryption\EncryptionRegistry;
use Slink\Shared\Infrastructure\Encryption\EncryptionService;
use Slink\Storage\Domain\Exception\SmbConfigurationIncompleteException;
use Slink\Storage\Infrastructure\Provider\SmbShareFactoryInterface;
use Slink\Storage\Infrastructure\Provider\SmbStorageUsageProvider;
use Tests\Support\MemoryProvider;

final class SmbStorageUsageProviderTest extends TestCase {
    protected function setUp(): void {
        EncryptionRegistry::setService(new EncryptionService('test-secret-key'));
    }

    /**
     * @param array<string, string>|null $config
     */
    #[Test]
    #[TestWith([null], 'nothing configured')]
    #[TestWith([['share' => 'myshare', 'username' => 'user']], 'no host')]
    #[TestWith([['host' => 'example.com', 'username' => 'user']], 'no share')]
    #[TestWith([['host' => 'example.com', 'share' => 'myshare']], 'no username')]
    public function itThrowsExceptionWhenConfigurationIsIncomplete(?array $config): void {
        $provider = new SmbStorageUsageProvider(new MemoryProvider(['storage.adapter.smb' => $config]));

        $this->expectException(SmbConfigurationIncompleteException::class);

        $provider->getUsage();
    }

    #[Test]
    #[TestWith([new AuthenticationException('Authentication failed')])]
    #[TestWith([new ConnectionRefusedException('Connection refused')])]
    public function itMapsConnectFailureToConfigurationError(ConnectException $failure): void {
        $provider = $this->providerForFailingShare($failure);

        $this->expectException(SmbConfigurationIncompleteException::class);

        $provider->getUsage();
    }

    #[Test]
    public function itAllowsAnEmptyUsername(): void {
        $share = $this->createStub(IShare::class);
        $share->method('stat')->willThrowException(new NotFoundException());

        $shareFactory = $this->createStub(SmbShareFactoryInterface::class);
        $shareFactory->method('create')->willReturn($share);

        $provider = new SmbStorageUsageProvider(new MemoryProvider([
            'storage.adapter.smb' => ['host' => 'example.com', 'share' => 'myshare', 'username' => ''],
        ]), $shareFactory);

        $this->assertSame(0, $provider->getUsage()->getUsedBytes());
    }

    private function providerForFailingShare(ConnectException $failure): SmbStorageUsageProvider {
        $config = [
            'host' => 'smb.example.test',
            'share' => 'slink',
            'username' => 'user',
            'password' => 'password',
        ];

        $configurationProvider = new MemoryProvider([
            'storage.adapter.smb' => $config,
            'storage.adapter.path' => 'slink',
        ]);

        $share = $this->createStub(IShare::class);
        $share->method('stat')->willThrowException($failure);
        $share->method('dir')->willThrowException($failure);

        $shareFactory = $this->createStub(SmbShareFactoryInterface::class);
        $shareFactory->method('create')->willReturn($share);

        return new SmbStorageUsageProvider($configurationProvider, $shareFactory);
    }
}
