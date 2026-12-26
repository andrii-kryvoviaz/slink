<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Access;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\ImageFormatFixtures;

final class PublicThumbnailAccessTest extends HttpTestCase {
  use ImageFormatFixtures;

  private const int SOURCE_WIDTH = 320;
  private const int SOURCE_HEIGHT = 200;

  private string $ownerToken = '';

  private function prepareFixtures(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->ownerToken = $this->actor('owner');
  }

  private function uploadSizedPng(bool $isPublic): string {
    $parameters = [];

    if ($isPublic) {
      $parameters['isPublic'] = 'true';
    }

    $this->client->request(
      'POST',
      '/api/media',
      $parameters,
      ['image' => $this->uploadedImage('png', $this->imageBytes('png', self::SOURCE_WIDTH, self::SOURCE_HEIGHT))],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken],
    );

    $response = $this->client->getResponse();
    self::assertSame(201, $response->getStatusCode(), 'Upload failed: ' . (string) $response->getContent());

    return $this->extractId((string) $response->getContent());
  }

  private function thumbnail(string $imageId): string {
    return \sprintf('/api/media/public/%s/thumbnail', $imageId);
  }

  #[Test]
  public function guestGetsCroppedWebpThumbnailOfPublicImage(): void {
    $this->prepareFixtures();
    $image = $this->uploadSizedPng(true);

    self::assertSame(200, $this->apiRequest('GET', $this->thumbnail($image)));
    self::assertSame('image/webp', $this->client->getResponse()->headers->get('Content-Type'));

    $served = VipsImage::newFromBuffer($this->client->getInternalResponse()->getContent());

    self::assertSame(80, $served->width);
    self::assertSame(80, $served->height);
  }

  #[Test]
  public function privateImageHasNoPublicThumbnail(): void {
    $this->prepareFixtures();
    $image = $this->uploadSizedPng(false);

    self::assertSame(404, $this->apiRequest('GET', $this->thumbnail($image), $this->ownerToken));
    self::assertSame(404, $this->apiRequest('GET', $this->thumbnail($image)));
  }
}
