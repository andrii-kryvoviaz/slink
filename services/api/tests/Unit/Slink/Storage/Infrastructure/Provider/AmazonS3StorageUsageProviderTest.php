<?php

declare(strict_types=1);

namespace Unit\Slink\Storage\Infrastructure\Provider;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Exception\S3BucketNotConfiguredException;
use Slink\Storage\Domain\Exception\StorageUsageMetricsDisabledException;
use Slink\Storage\Infrastructure\Provider\AmazonS3StorageUsageProvider;
use Tests\Support\MemoryProvider;

final class AmazonS3StorageUsageProviderTest extends TestCase {
    #[Test]
    public function itThrowsExceptionWhenBucketIsNotConfigured(): void {
        $configurationProvider = new MemoryProvider(['storage.adapter.s3.bucket' => null]);

        $provider = new AmazonS3StorageUsageProvider($configurationProvider);

        $this->expectException(S3BucketNotConfiguredException::class);

        $provider->getUsage();
    }

    #[Test]
    public function itThrowsExceptionWhenBucketIsEmpty(): void {
        $configurationProvider = new MemoryProvider(['storage.adapter.s3.bucket' => '']);

        $provider = new AmazonS3StorageUsageProvider($configurationProvider);

        $this->expectException(S3BucketNotConfiguredException::class);

        $provider->getUsage();
    }

    #[Test]
    public function itThrowsMetricsDisabledExceptionWhenBucketIsConfigured(): void {
        $configurationProvider = new MemoryProvider(['storage.adapter.s3.bucket' => 'my-bucket']);

        $provider = new AmazonS3StorageUsageProvider($configurationProvider);

        $this->expectException(StorageUsageMetricsDisabledException::class);
        $this->expectExceptionMessage('S3 usage calculation disabled to avoid high API costs. Consider using CloudWatch metrics for accurate usage data.');

        $provider->getUsage();
    }
}