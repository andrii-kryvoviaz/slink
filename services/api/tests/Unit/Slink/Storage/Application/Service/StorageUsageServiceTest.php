<?php

declare(strict_types=1);

namespace Unit\Slink\Storage\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Storage\Application\Service\StorageUsageService;
use Slink\Storage\Domain\Exception\StorageProviderNotConfiguredException;
use Slink\Storage\Domain\Service\StorageUsageProviderInterface;
use Slink\Storage\Domain\ValueObject\StorageUsage;
use Slink\Storage\Domain\Service\StorageUsageProviderLocatorInterface;
use Tests\Support\MemoryProvider;

final class StorageUsageServiceTest extends TestCase {
    private StorageUsageProviderLocatorInterface $providerLocator;

    protected function setUp(): void {
        $this->providerLocator = $this->createStub(StorageUsageProviderLocatorInterface::class);
    }

    #[Test]
    #[TestWith(['local', StorageProvider::Local])]
    #[TestWith(['s3', StorageProvider::AmazonS3])]
    #[TestWith(['smb', StorageProvider::SmbShare])]
    public function itReturnsTheUsageOfTheConfiguredProvider(string $configured, StorageProvider $expected): void {
        $expectedUsage = new StorageUsage($configured, 1024, 10240, 5);
        $provider = $this->createMock(StorageUsageProviderInterface::class);

        $configurationProvider = new MemoryProvider(['storage.provider' => $configured]);
        $providerLocator = $this->createMock(StorageUsageProviderLocatorInterface::class);

        $providerLocator
            ->expects($this->once())
            ->method('getProvider')
            ->with($expected)
            ->willReturn($provider);

        $provider
            ->expects($this->once())
            ->method('getUsage')
            ->willReturn($expectedUsage);

        $service = new StorageUsageService($providerLocator, $configurationProvider);

        $this->assertSame($expectedUsage, $service->getCurrentUsage());
    }

    #[Test]
    #[TestWith([null])]
    #[TestWith([''])]
    public function itThrowsExceptionWhenProviderIsNotConfigured(?string $configured): void {
        $configurationProvider = new MemoryProvider(['storage.provider' => $configured]);

        $service = new StorageUsageService($this->providerLocator, $configurationProvider);

        $this->expectException(StorageProviderNotConfiguredException::class);

        $service->getCurrentUsage();
    }
}