<?php

declare(strict_types=1);

namespace Tests\Integration\Http\External;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\ImageFormatFixtures;

#[Group('sc-1213')]
final class ExternalUploadSignatureTest extends HttpTestCase {
  use ImageFormatFixtures;

  private const int SOURCE_WIDTH = 400;
  private const int SOURCE_HEIGHT = 350;

  #[Test]
  public function variantShareStoredInTheLegacyFormStillServesTheVariant(): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => false]);
    $this->saveSettings('share', ['enableUrlShortening' => false]);
    $this->createUser('signature-owner@local.test', 'signatureowner', self::PASSWORD);
    $token = $this->login('signatureowner', self::PASSWORD);
    $apiKey = $this->createApiKey($token)['key'];
    $this->enableAutoPublish($token);

    $upload = $this->externalUpload($apiKey);

    $secret = static::getContainer()->getParameter('kernel.secret');
    self::assertIsString($secret);
    $variant = \sprintf(
      '%s.png?width=300&height=300&crop=1&s=%s',
      $upload['id'],
      \hash_hmac('sha256', $upload['id'] . ':crop=1:height=300:width=300', $secret),
    );

    self::assertSame('media/' . $variant, $upload['thumbnailUrl']);

    foreach (['image/', 'media/'] as $prefix) {
      $this->client->request('GET', '/api/' . $prefix . $variant);
      $response = $this->client->getResponse();
      self::assertSame(200, $response->getStatusCode(), 'Stored target path did not serve content.');

      $served = VipsImage::newFromBuffer($this->client->getInternalResponse()->getContent());
      self::assertSame([300, 300], [$served->width, $served->height]);
    }
  }

  /**
   * @return array{id: string, thumbnailUrl: string}
   */
  private function externalUpload(string $apiKey): array {
    $bytes = $this->imageBytes('png', self::SOURCE_WIDTH, self::SOURCE_HEIGHT);

    $this->client->request(
      'POST',
      '/api/external/upload',
      [],
      ['image' => $this->uploadedImage('png', $bytes)],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $apiKey],
    );

    $response = $this->client->getResponse();
    self::assertSame(201, $response->getStatusCode(), 'External upload failed: ' . (string) $response->getContent());

    /** @var array{id: string, thumbnailUrl: string} $payload */
    $payload = \json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

    return $payload;
  }
}
