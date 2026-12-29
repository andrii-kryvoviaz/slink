<?php

declare(strict_types=1);

namespace Tests\Integration\Storage;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('storage-integration')]
final class AmazonS3HttpRoundtripTest extends HttpTestCase {
  public static function setUpBeforeClass(): void {
    self::ensureSeaweedFsReachable();

    parent::setUpBeforeClass();
  }

  protected function setUp(): void {
    parent::setUp();

    $this->useEnv([
      'STORAGE_PROVIDER' => 's3',
      'AMAZON_S3_REGION' => 'us-east-1',
      'AMAZON_S3_BUCKET' => StorageTestEnvironment::s3Bucket(),
      'AMAZON_S3_ACCESS_KEY_ID' => StorageTestEnvironment::s3Key(),
      'AMAZON_S3_SECRET_ACCESS_KEY' => StorageTestEnvironment::s3Secret(),
      'AMAZON_S3_ENDPOINT' => StorageTestEnvironment::s3Endpoint(),
      'AMAZON_S3_USE_CUSTOM_PROVIDER' => 'true',
      'AMAZON_S3_FORCE_PATH_STYLE' => 'true',
      'AMAZON_S3_USE_IAM_ROLE' => 'false',
    ]);
  }

  #[Test]
  public function itUploadsReadsAndDeletesImageThroughHttpWithS3Storage(): void {
    $this->createUser('s3-owner@local.test', 's3owner', self::PASSWORD);
    $token = $this->login('s3owner', self::PASSWORD);

    $imageId = $this->uploadImage($token, true);
    self::assertNotSame('', $imageId);

    $fileName = $this->fetchFileName($token, $imageId);

    $status = $this->apiRequest('GET', '/api/image/' . $fileName, $token);
    self::assertSame(200, $status, 'Image content request failed: ' . (string) $this->client->getResponse()->getContent());

    $response = $this->client->getResponse();
    $content = $this->client->getInternalResponse()->getContent();
    self::assertNotSame('', $content, 'Image content served from S3 must not be empty.');
    self::assertStringStartsWith('image/', (string) $response->headers->get('Content-Type'));

    self::assertSame(206, $this->apiRequest('GET', '/api/image/' . $fileName, $token, ['HTTP_RANGE' => 'bytes=10-19']));
    self::assertSame(\substr($content, 10, 10), $this->client->getInternalResponse()->getContent());
    self::assertSame(
      \sprintf('bytes 10-19/%d', \strlen($content)),
      $this->client->getResponse()->headers->get('Content-Range'),
    );

    $deleteStatus = $this->apiRequest('DELETE', '/api/media/' . $imageId, $token);
    self::assertContains($deleteStatus, [200, 204], 'Delete failed: ' . (string) $this->client->getResponse()->getContent());

    self::assertSame(404, $this->apiRequest('GET', '/api/image/' . $fileName, $token));
  }

  private function fetchFileName(string $token, string $imageId): string {
    $status = $this->apiRequest('GET', \sprintf('/api/media/%s', $imageId), $token);
    self::assertSame(200, $status, 'Detail request failed: ' . (string) $this->client->getResponse()->getContent());

    /** @var array{media?: array{fileName?: string}} $payload */
    $payload = \json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    $fileName = $payload['media']['fileName'] ?? '';

    self::assertNotSame('', $fileName, 'Image detail must expose the stored file name.');

    return $fileName;
  }

  private static function ensureSeaweedFsReachable(): void {
    if (StorageTestEnvironment::probeHttp(StorageTestEnvironment::s3Endpoint() . '/healthz')) {
      return;
    }

    StorageTestEnvironment::abortBackendNotReachable('S3');
  }
}
