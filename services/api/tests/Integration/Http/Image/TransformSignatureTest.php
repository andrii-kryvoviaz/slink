<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use Jcupitt\Vips\Image as VipsImage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\Service\UrlSignatureInterface;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\ImageFormatFixtures;

final class TransformSignatureTest extends HttpTestCase {
  use ImageFormatFixtures;

  private const int SOURCE_SIZE = 64;
  private const int TARGET_WIDTH = 32;

  private string $token = '';
  private string $nonOwnerToken = '';

  private function bootActors(): void {
    $this->token = $this->actor('owner');
    $this->nonOwnerToken = $this->actor('nonOwner');
  }

  private function signature(): UrlSignatureInterface {
    /** @var UrlSignatureInterface $signature */
    $signature = static::getContainer()->get(UrlSignatureInterface::class);

    return $signature;
  }

  private function fetchContentWithToken(string $path, ?string $token): string {
    $headers = $token === null ? [] : ['HTTP_AUTHORIZATION' => 'Bearer ' . $token];
    $this->client->request('GET', $path, [], [], $headers);

    $response = $this->client->getResponse();
    self::assertSame(200, $response->getStatusCode(), 'Image content request failed: ' . (string) $response->getContent());

    return $this->client->getInternalResponse()->getContent();
  }

  private function uploadSizedPng(string $token): string {
    $bytes = $this->imageBytes('png', self::SOURCE_SIZE, self::SOURCE_SIZE);
    $file = $this->uploadedImage('png', $bytes);

    $this->client->request(
      'POST',
      '/api/media',
      [],
      ['image' => $file],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $token],
    );

    $response = $this->client->getResponse();
    self::assertContains(
      $response->getStatusCode(),
      [200, 201],
      'Upload failed: ' . (string) $response->getContent(),
    );

    return $this->extractId((string) $response->getContent());
  }

  private function publishImageShareWithWidth(string $imageId, int $width): void {
    $this->apiRequest('POST', \sprintf('/api/media/%s/shares?width=%d', $imageId, $width), $this->token);

    $response = $this->client->getResponse();
    self::assertContains(
      $response->getStatusCode(),
      [200, 201],
      'Create share failed: ' . (string) $response->getContent(),
    );

    $this->publishShare($this->token, $this->extractId((string) $response->getContent()));
  }

  private function assertRefused(string $imageId, string $query, ?string $token): void {
    foreach (['media', 'image'] as $prefix) {
      foreach (['GET', 'HEAD'] as $method) {
        $path = \sprintf('/api/%s/%s.png?%s', $prefix, $imageId, $query);

        self::assertSame(404, $this->apiRequest($method, $path, $token), $method . ' ' . $path);
        self::assertStringStartsNotWith('image/', (string) $this->client->getResponse()->headers->get('Content-Type'));
      }
    }
  }

  private function decodedWidth(string $bytes): int {
    self::assertNotSame('', $bytes, 'Served image body is empty.');

    return VipsImage::newFromBuffer($bytes)->width;
  }

  #[Test]
  public function ownerUnsignedTransformIsApplied(): void {
    $this->token = $this->actor('owner');
    $image = $this->uploadSizedPng($this->token);

    $served = $this->fetchContentWithToken(\sprintf('/api/image/%s.png?width=%d', $image, self::TARGET_WIDTH), $this->token);

    self::assertSame(self::TARGET_WIDTH, $this->decodedWidth($served), 'Owner unsigned transform was not applied.');
  }

  #[Test]
  public function nonOwnerUnsignedTransformIsNotFound(): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => false]);
    $this->bootActors();
    $image = $this->uploadSizedPng($this->token);
    $this->publishImageShareWithWidth($image, self::TARGET_WIDTH);

    $this->assertRefused($image, \sprintf('width=%d', self::TARGET_WIDTH), $this->nonOwnerToken);
  }

  #[Test]
  public function nonOwnerTamperedTransformIsNotFound(): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => false]);
    $this->bootActors();
    $image = $this->uploadSizedPng($this->token);
    $this->publishImageShareWithWidth($image, self::TARGET_WIDTH);

    $foreign = $this->signature()->sign($image, ['width' => self::SOURCE_SIZE]);
    $valid = $this->signature()->sign($image, ['width' => self::TARGET_WIDTH]);

    $this->assertRefused($image, \sprintf('width=%d&s=%s', self::TARGET_WIDTH, $foreign), $this->nonOwnerToken);
    $this->assertRefused($image, \sprintf('width=%d&s=%s', self::SOURCE_SIZE, $valid), $this->nonOwnerToken);
    $this->assertRefused($image, \sprintf('width=%d&filter=noir&s=%s', self::TARGET_WIDTH, $valid), $this->nonOwnerToken);
    $this->assertRefused($image, \sprintf('width=%d&s=', self::TARGET_WIDTH), $this->nonOwnerToken);
  }

  #[Test]
  public function guestUnsignedTransformIsNotFound(): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'requireAuthForMediaShares' => false]);
    $this->token = $this->actor('owner');
    $image = $this->uploadSizedPng($this->token);
    $this->publishImageShareWithWidth($image, self::TARGET_WIDTH);

    $path = \sprintf('/api/media/%s.png', $image);
    $unsigned = \sprintf('%s?width=%d', $path, self::TARGET_WIDTH);
    $valid = $this->signature()->sign($image, ['width' => self::TARGET_WIDTH]);
    $served = $this->fetchContentWithToken(\sprintf('%s&s=%s', $unsigned, $valid), null);

    self::assertSame(self::TARGET_WIDTH, $this->decodedWidth($served), 'Guest signed share transform did not resize.');
    self::assertSame(404, $this->apiRequest('GET', $path), 'Guest request without parameters was served.');
    $this->assertRefused($image, \sprintf('width=%d', self::TARGET_WIDTH), null);
  }

  #[Test]
  #[TestWith(['width=32'])]
  #[TestWith(['height=32'])]
  #[TestWith(['crop=true'])]
  #[TestWith(['filter=noir'])]
  #[TestWith(['width=0'])]
  public function anUnsignedTransformNeverFallsBackToTheSharedOriginal(string $query): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => false]);
    $this->bootActors();
    $image = $this->uploadSizedPng($this->token);
    $this->publishShare($this->token, $this->createImageShare($this->token, $image));

    self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/media/%s.png', $image), $this->nonOwnerToken));
    $this->assertRefused($image, $query, $this->nonOwnerToken);
    $this->assertRefused($image, $query, null);
  }

  #[Test]
  public function nonOwnerSignedShareTransformResizes(): void {
    $this->setAccessSettings(['requireAuthForMediaShares' => false]);
    $this->bootActors();
    $image = $this->uploadSizedPng($this->token);
    $this->publishImageShareWithWidth($image, self::TARGET_WIDTH);

    $valid = $this->signature()->sign($image, ['width' => self::TARGET_WIDTH]);
    $served = $this->fetchContentWithToken(
      \sprintf('/api/image/%s.png?width=%d&s=%s', $image, self::TARGET_WIDTH, $valid),
      $this->nonOwnerToken,
    );

    self::assertSame(self::TARGET_WIDTH, $this->decodedWidth($served), 'Non-owner signed share transform did not resize.');
  }
}
