<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class ImageMutationTest extends HttpTestCase {
  private string $ownerToken = '';

  /**
   * @return array<string, mixed>
   */
  private function getImageDetail(string $token, string $imageId): array {
    $status = $this->apiRequest('GET', \sprintf('/api/image/%s/detail', $imageId), $token);
    self::assertSame(200, $status, 'Detail request failed: ' . (string) $this->client->getResponse()->getContent());

    /** @var array{data?: array<string, mixed>} $payload */
    $payload = \json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

    return $payload['data'] ?? [];
  }

  #[Test]
  public function ownerCanUpdateVisibilityAndDescription(): void {
    $this->ownerToken = $this->actor('owner');
    $text = 'Don\'t <b>"x"</b> &lt; &amp;';

    $imageId = $this->uploadImage($this->ownerToken, false);

    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/image/%s', $imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['description' => $text, 'isPublic' => true, 'alt' => $text], JSON_THROW_ON_ERROR),
    );

    self::assertContains($status, [200, 204], 'Update failed: ' . (string) $this->client->getResponse()->getContent());

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertTrue($detail['isPublic'] ?? null);
    self::assertSame($text, $detail['caption'] ?? null);
    self::assertArrayNotHasKey('description', $detail);
    self::assertSame($text, $detail['alt'] ?? null);
  }

  #[Test]
  public function partialUpdatePreservesUntouchedFields(): void {
    $this->ownerToken = $this->actor('owner');

    $imageId = $this->uploadImage($this->ownerToken, false);

    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/image/%s', $imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['alt' => 'A red bicycle'], JSON_THROW_ON_ERROR),
    );
    self::assertContains($status, [200, 204], 'Alt-only update failed: ' . (string) $this->client->getResponse()->getContent());

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertSame('A red bicycle', $detail['alt'] ?? null);
    self::assertSame('', $detail['caption'] ?? null);
    self::assertFalse($detail['isPublic'] ?? null);

    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/image/%s', $imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['description' => 'updated caption', 'isPublic' => true], JSON_THROW_ON_ERROR),
    );
    self::assertContains($status, [200, 204], 'Update failed: ' . (string) $this->client->getResponse()->getContent());

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertSame('A red bicycle', $detail['alt'] ?? null);
    self::assertSame('updated caption', $detail['caption'] ?? null);
    self::assertTrue($detail['isPublic'] ?? null);
  }

  /**
   * @param array<string, mixed> $body
   */
  private function patchImage(string $path, string $token, array $body): void {
    $status = $this->apiRequest(
      'PATCH',
      $path,
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode($body, JSON_THROW_ON_ERROR),
    );

    self::assertContains($status, [200, 204], 'Update failed: ' . (string) $this->client->getResponse()->getContent());
  }

  #[Test]
  public function descriptionOnlyUpdateKeepsVisibility(): void {
    $this->ownerToken = $this->actor('owner');

    $imageId = $this->uploadImage($this->ownerToken, true);

    $this->patchImage(\sprintf('/api/image/%s', $imageId), $this->ownerToken, ['description' => 'x']);

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertSame('x', $detail['caption'] ?? null);
    self::assertTrue($detail['isPublic'] ?? null);
  }

  #[Test]
  public function visibilityOnlyUpdateKeepsDescription(): void {
    $this->ownerToken = $this->actor('owner');

    $imageId = $this->uploadImage($this->ownerToken, false);
    $path = \sprintf('/api/image/%s', $imageId);

    $this->patchImage($path, $this->ownerToken, ['description' => 'kept caption']);
    $this->patchImage($path, $this->ownerToken, ['isPublic' => true]);

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertTrue($detail['isPublic'] ?? null);
    self::assertSame('kept caption', $detail['caption'] ?? null);
  }

  #[Test]
  public function adminVisibilityOnlyUpdateKeepsDescription(): void {
    $this->ownerToken = $this->actor('owner');
    $adminToken = $this->bootAdmin();

    $imageId = $this->uploadImage($this->ownerToken, false);

    $this->patchImage(\sprintf('/api/image/%s', $imageId), $this->ownerToken, ['description' => 'kept caption']);
    $this->patchImage(\sprintf('/api/admin/image/%s', $imageId), $adminToken, ['isPublic' => true]);

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertTrue($detail['isPublic'] ?? null);
    self::assertSame('kept caption', $detail['caption'] ?? null);
  }

  #[Test]
  public function emptyStringClearsAlt(): void {
    $this->ownerToken = $this->actor('owner');

    $imageId = $this->uploadImage($this->ownerToken, true);

    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/image/%s', $imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['alt' => 'A red bicycle'], JSON_THROW_ON_ERROR),
    );
    self::assertContains($status, [200, 204], 'Alt update failed: ' . (string) $this->client->getResponse()->getContent());

    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/image/%s', $imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['alt' => ''], JSON_THROW_ON_ERROR),
    );
    self::assertContains($status, [200, 204], 'Alt clear failed: ' . (string) $this->client->getResponse()->getContent());

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertSame('', $detail['alt'] ?? null);
  }

  #[Test]
  public function ownerCanDeleteImageThenDetailReturnsNotFound(): void {
    $this->ownerToken = $this->actor('owner');

    $imageId = $this->uploadImage($this->ownerToken, true);

    $status = $this->apiRequest('DELETE', \sprintf('/api/image/%s', $imageId), $this->ownerToken);
    self::assertContains($status, [200, 204], 'Delete failed: ' . (string) $this->client->getResponse()->getContent());

    self::assertSame(404, $this->apiRequest('GET', \sprintf('/api/image/%s/detail', $imageId), $this->ownerToken));
  }

  #[Test]
  public function updateForcesImagePublicWhenOnlyPublicImagesAreAllowed(): void {
    $this->ownerToken = $this->actor('owner');
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->saveSettings('image', [
      'maxSize' => '15M',
      'stripExifMetadata' => true,
      'compressionQuality' => 80,
      'allowOnlyPublicImages' => true,
    ]);

    self::assertSame(204, $this->apiRequest(
      'PATCH',
      \sprintf('/api/image/%s', $imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['isPublic' => false], JSON_THROW_ON_ERROR),
    ));

    self::assertTrue($this->getImageDetail($this->ownerToken, $imageId)['isPublic'] ?? null);
  }
}
