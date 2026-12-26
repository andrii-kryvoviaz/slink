<?php

declare(strict_types=1);

namespace Unit\Slink\Settings\Domain\ValueObject\Storage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Settings\Domain\Exception\S3BucketNotConfiguredException;
use Slink\Settings\Domain\Exception\S3CredentialsNotConfiguredException;
use Slink\Settings\Domain\Exception\S3EndpointNotValidException;
use Slink\Settings\Domain\Exception\S3RegionNotConfiguredException;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Settings\Domain\ValueObject\Storage\AmazonS3StorageSettings;
use Slink\Shared\Infrastructure\Encryption\EncryptionRegistry;
use Slink\Shared\Infrastructure\Encryption\EncryptionService;

final class AmazonS3StorageSettingsTest extends TestCase {
  private const array PAYLOAD = [
    'region' => 'us-east-1',
    'bucket' => 'test-bucket',
    'key' => 'access-key',
    'secret' => 'secret-key',
  ];

  protected function setUp(): void {
    EncryptionRegistry::setService(new EncryptionService('test-secret-key'));
  }

  #[Test]
  public function itSerializesCustomProviderSettings(): void {
    $payload = [
      'region' => 'us-east-1',
      'bucket' => 'test-bucket',
      'key' => 'access-key',
      'secret' => 'secret-key',
      'endpoint' => 'http://minio:9000',
      'useCustomProvider' => true,
      'forcePathStyle' => true,
    ];

    $settings = AmazonS3StorageSettings::fromPayload($payload);
    $serialized = $settings->toPayload();

    $this->assertSame('us-east-1', $serialized['region']);
    $this->assertSame('test-bucket', $serialized['bucket']);
    $this->assertSame('http://minio:9000', $serialized['endpoint']);
    $this->assertTrue($serialized['useCustomProvider']);
    $this->assertTrue($serialized['forcePathStyle']);
    $this->assertStringStartsWith('enc:v1:', $serialized['key']);
    $this->assertStringStartsWith('enc:v1:', $serialized['secret']);
    $this->assertSame('access-key', $settings->getKey());
    $this->assertSame('secret-key', $settings->getSecret());
    $this->assertTrue($settings->usesCustomProvider());
    $this->assertTrue($settings->isForcePathStyle());
  }

  #[Test]
  public function itDefaultsCustomProviderFlagsToFalse(): void {
    $payload = [
      'region' => 'us-east-1',
      'bucket' => 'test-bucket',
      'key' => 'access-key',
      'secret' => 'secret-key',
    ];

    $settings = AmazonS3StorageSettings::fromPayload($payload);
    $serialized = $settings->toPayload();

    $this->assertArrayHasKey('useCustomProvider', $serialized);
    $this->assertArrayHasKey('forcePathStyle', $serialized);
    $this->assertFalse($settings->usesCustomProvider());
    $this->assertFalse($settings->isForcePathStyle());
  }

  /**
   * @param array<string, mixed> $changes
   * @param class-string<\Throwable> $exception
   */
  #[Test]
  #[TestWith([['region' => '', 'useCustomProvider' => false], S3RegionNotConfiguredException::class], 'region')]
  #[TestWith([['bucket' => ''], S3BucketNotConfiguredException::class], 'bucket')]
  #[TestWith([['key' => ''], S3CredentialsNotConfiguredException::class], 'key')]
  #[TestWith([['secret' => ''], S3CredentialsNotConfiguredException::class], 'secret')]
  #[TestWith([['region' => '', 'key' => '', 'secret' => '', 'useIamRole' => true], S3RegionNotConfiguredException::class], 'region with IAM role')]
  #[TestWith([['bucket' => '', 'key' => '', 'secret' => '', 'useIamRole' => true], S3BucketNotConfiguredException::class], 'bucket with IAM role')]
  public function itRequiresEveryAwsValue(array $changes, string $exception): void {
    $this->expectException($exception);

    AmazonS3StorageSettings::fromPayload([...self::PAYLOAD, ...$changes]);
  }

  #[Test]
  public function itAllowsEmptyRegionWhenCustomProviderIsEnabled(): void {
    $payload = [
      'region' => '',
      'bucket' => 'test-bucket',
      'key' => 'access-key',
      'secret' => 'secret-key',
      'useCustomProvider' => true,
    ];

    $settings = AmazonS3StorageSettings::fromPayload($payload);

    $this->assertSame('', $settings->getRegion());
  }

  #[Test]
  public function itCreatesSettingsFromConfigurationProvider(): void {
    $configProvider = $this->createStub(ConfigurationProviderInterface::class);
    $configProvider->method('get')
      ->willReturnMap([
        ['storage.adapter.s3.region', 'us-west-2'],
        ['storage.adapter.s3.bucket', 'my-bucket'],
        ['storage.adapter.s3.key', 'my-key'],
        ['storage.adapter.s3.secret', 'my-secret'],
        ['storage.adapter.s3.endpoint', 'http://custom:9000'],
        ['storage.adapter.s3.useCustomProvider', true],
        ['storage.adapter.s3.forcePathStyle', true],
      ]);

    $settings = AmazonS3StorageSettings::fromConfig($configProvider);

    $this->assertSame('us-west-2', $settings->getRegion());
    $this->assertSame('my-bucket', $settings->getBucket());
    $this->assertSame('my-key', $settings->getKey());
    $this->assertSame('my-secret', $settings->getSecret());
    $this->assertSame('http://custom:9000', $settings->getEndpoint());
    $this->assertTrue($settings->usesCustomProvider());
    $this->assertTrue($settings->isForcePathStyle());
  }

  #[Test]
  public function itReadsTheIamRoleFromConfigurationProvider(): void {
    $configProvider = $this->createStub(ConfigurationProviderInterface::class);
    $configProvider->method('get')
      ->willReturnMap([
        ['storage.adapter.s3.region', 'us-west-2'],
        ['storage.adapter.s3.bucket', 'my-bucket'],
        ['storage.adapter.s3.useIamRole', true],
      ]);

    $this->assertTrue(AmazonS3StorageSettings::fromConfig($configProvider)->usesIamRole());
  }

  #[Test]
  public function itBuildsClientConfigForAwsProvider(): void {
    $payload = [
      'region' => 'us-east-1',
      'bucket' => 'test-bucket',
      'key' => 'access-key',
      'secret' => 'secret-key',
      'useCustomProvider' => false,
    ];

    $settings = AmazonS3StorageSettings::fromPayload($payload);
    $config = $settings->toClientConfig();

    $this->assertSame('latest', $config['version']);
    $this->assertSame('us-east-1', $config['region']);
    $this->assertSame('access-key', $config['credentials']['key']);
    $this->assertSame('secret-key', $config['credentials']['secret']);
    $this->assertArrayNotHasKey('endpoint', $config);
    $this->assertArrayNotHasKey('use_path_style_endpoint', $config);
  }

  #[Test]
  public function itBuildsClientConfigForCustomProvider(): void {
    $payload = [
      'region' => 'custom-region',
      'bucket' => 'test-bucket',
      'key' => 'access-key',
      'secret' => 'secret-key',
      'endpoint' => 'http://minio:9000',
      'useCustomProvider' => true,
      'forcePathStyle' => true,
    ];

    $settings = AmazonS3StorageSettings::fromPayload($payload);
    $config = $settings->toClientConfig();

    $this->assertSame('custom-region', $config['region']);
    $this->assertSame('http://minio:9000', $config['endpoint']);
    $this->assertTrue($config['use_path_style_endpoint']);
  }

  #[Test]
  public function itUsesAutoRegionForCustomProviderWithEmptyRegion(): void {
    $payload = [
      'region' => '',
      'bucket' => 'test-bucket',
      'key' => 'access-key',
      'secret' => 'secret-key',
      'endpoint' => 'http://minio:9000',
      'useCustomProvider' => true,
    ];

    $settings = AmazonS3StorageSettings::fromPayload($payload);
    $config = $settings->toClientConfig();

    $this->assertSame('auto', $config['region']);
  }

  #[Test]
  public function itAllowsEmptyCredentialsWhenIamRoleEnabled(): void {
    $payload = [
      'region' => 'us-east-1',
      'bucket' => 'test-bucket',
      'key' => '',
      'secret' => '',
      'useIamRole' => true,
      'useCustomProvider' => false,
    ];

    $settings = AmazonS3StorageSettings::fromPayload($payload);

    $this->assertTrue($settings->usesIamRole());
    $this->assertTrue($settings->toPayload()['useIamRole']);
  }

  #[Test]
  public function itOmitsCredentialsFromClientConfigWhenIamRoleEnabled(): void {
    $payload = [
      'region' => 'us-east-1',
      'bucket' => 'test-bucket',
      'key' => '',
      'secret' => '',
      'useIamRole' => true,
      'useCustomProvider' => false,
    ];

    $settings = AmazonS3StorageSettings::fromPayload($payload);
    $config = $settings->toClientConfig();

    $this->assertArrayNotHasKey('credentials', $config);
    $this->assertSame('us-east-1', $config['region']);
    $this->assertSame('latest', $config['version']);
  }

  #[Test]
  public function itIgnoresIamRoleFlagForCustomProvider(): void {
    $payloadWithCredentials = [
      'region' => 'custom-region',
      'bucket' => 'test-bucket',
      'key' => 'access-key',
      'secret' => 'secret-key',
      'endpoint' => 'http://minio:9000',
      'useCustomProvider' => true,
      'useIamRole' => true,
    ];

    $settings = AmazonS3StorageSettings::fromPayload($payloadWithCredentials);
    $this->assertFalse($settings->usesIamRole());

    $payloadWithoutCredentials = [
      'region' => 'custom-region',
      'bucket' => 'test-bucket',
      'key' => '',
      'secret' => 'secret-key',
      'endpoint' => 'http://minio:9000',
      'useCustomProvider' => true,
      'useIamRole' => true,
    ];

    $this->expectException(S3CredentialsNotConfiguredException::class);

    AmazonS3StorageSettings::fromPayload($payloadWithoutCredentials);
  }

  /**
   * @param array<string, mixed> $changes
   */
  #[Test]
  #[TestWith([['endpoint' => 's3.us-east-005.backblazeb2.com'], 'https://s3.us-east-005.backblazeb2.com', true], 'no scheme')]
  #[TestWith([['endpoint' => 'http://localhost:9000', 'useCustomProvider' => null], 'http://localhost:9000', true], 'explicit scheme')]
  #[TestWith([['endpoint' => '  http://localhost:9000  '], 'http://localhost:9000', true], 'surrounding spaces')]
  #[TestWith([['endpoint' => '   '], null, false], 'blank')]
  #[TestWith([[], null, false], 'absent')]
  public function itNormalizesTheEndpoint(array $changes, ?string $endpoint, bool $custom): void {
    $settings = AmazonS3StorageSettings::fromPayload([...self::PAYLOAD, ...$changes]);

    $this->assertSame($endpoint, $settings->getEndpoint());
    $this->assertSame($custom, $settings->usesCustomProvider());
  }

  #[Test]
  public function itThrowsExceptionWhenEndpointIsNotAValidUrl(): void {
    $payload = [
      'region' => 'us-east-1',
      'bucket' => 'test-bucket',
      'key' => 'access-key',
      'secret' => 'secret-key',
      'endpoint' => 'not a url',
    ];

    $this->expectException(S3EndpointNotValidException::class);

    AmazonS3StorageSettings::fromPayload($payload);
  }
}
