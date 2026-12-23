<?php

declare(strict_types=1);

namespace Unit\Slink\Storage\Domain\ValueObject;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Storage\Domain\ValueObject\StorageUsage;

final class StorageUsageTest extends TestCase {
    #[Test]
    public function itCalculatesUsagePercentageCorrectly(): void {
        $storageUsage = new StorageUsage(
            provider: 'local',
            usedBytes: 7500,
            totalBytes: 10000
        );

        $this->assertSame(75.0, $storageUsage->getUsagePercentage());
    }

    #[Test]
    public function itReturnsNullUsagePercentageWhenTotalBytesIsZero(): void {
        $storageUsage = new StorageUsage(
            provider: 'local',
            usedBytes: 1024,
            totalBytes: 0
        );

        $this->assertNull($storageUsage->getUsagePercentage());
    }

    #[Test]
    public function itReturnsNullUsagePercentageWhenTotalBytesIsNull(): void {
        $storageUsage = new StorageUsage(
            provider: 'local',
            usedBytes: 1024,
            totalBytes: null
        );

        $this->assertNull($storageUsage->getUsagePercentage());
    }

    #[Test]
    public function itConvertsToPayloadCorrectly(): void {
        $storageUsage = new StorageUsage(
            provider: 'smb',
            usedBytes: 5120,
            totalBytes: 20480,
            fileCount: 42,
            cacheBytes: 1024,
            cacheFileCount: 7
        );

        $expectedPayload = [
            'provider' => 'smb',
            'usedBytes' => 5120,
            'totalBytes' => 20480,
            'fileCount' => 42,
            'usagePercentage' => 25.0,
            'cacheBytes' => 1024,
            'cacheFileCount' => 7,
        ];

        $this->assertSame($expectedPayload, $storageUsage->toPayload());
    }

    #[Test]
    public function itConvertsToPayloadWithNullValues(): void {
        $storageUsage = new StorageUsage(
            provider: 'local',
            usedBytes: 1024
        );

        $expectedPayload = [
            'provider' => 'local',
            'usedBytes' => 1024,
            'totalBytes' => null,
            'fileCount' => 0,
            'usagePercentage' => null,
            'cacheBytes' => 0,
            'cacheFileCount' => 0,
        ];

        $this->assertSame($expectedPayload, $storageUsage->toPayload());
    }
}