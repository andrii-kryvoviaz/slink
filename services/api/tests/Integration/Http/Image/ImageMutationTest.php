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
    $status = $this->apiRequest('GET', \sprintf('/api/media/%s', $imageId), $token);
    self::assertSame(200, $status, 'Detail request failed: ' . (string) $this->client->getResponse()->getContent());

    /** @var array{data?: array<string, mixed>} $payload */
    $payload = \json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

    return $payload['data'] ?? $payload;
  }

  #[Test]
  public function ownerCanUpdateDescriptionAndAlt(): void {
    $this->ownerToken = $this->actor('owner');
    $text = 'Don\'t <b>"x"</b> &lt; &amp;';

    $imageId = $this->uploadImage($this->ownerToken, false);

    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/media/%s', $imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['description' => $text, 'alt' => $text], JSON_THROW_ON_ERROR),
    );

    self::assertContains($status, [200, 204], 'Update failed: ' . (string) $this->client->getResponse()->getContent());

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertSame($text, $detail['description'] ?? null);
    self::assertSame($text, $detail['media']['alt'] ?? null);
  }

  #[Test]
  public function partialUpdatePreservesUntouchedFields(): void {
    $this->ownerToken = $this->actor('owner');

    $imageId = $this->uploadImage($this->ownerToken, false);

    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/media/%s', $imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['alt' => 'A red bicycle'], JSON_THROW_ON_ERROR),
    );
    self::assertContains($status, [200, 204], 'Alt-only update failed: ' . (string) $this->client->getResponse()->getContent());

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertSame('A red bicycle', $detail['media']['alt'] ?? null);
    self::assertSame('', $detail['description'] ?? null);
    self::assertFalse($detail['isPublic'] ?? null);

    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/media/%s', $imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['description' => 'updated caption'], JSON_THROW_ON_ERROR),
    );
    self::assertContains($status, [200, 204], 'Update failed: ' . (string) $this->client->getResponse()->getContent());

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertSame('A red bicycle', $detail['media']['alt'] ?? null);
    self::assertSame('updated caption', $detail['description'] ?? null);
    self::assertFalse($detail['isPublic'] ?? null);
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

    $this->patchImage(\sprintf('/api/media/%s', $imageId), $this->ownerToken, ['description' => 'x']);

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertSame('x', $detail['description'] ?? null);
    self::assertTrue($detail['isPublic'] ?? null);
  }

  #[Test]
  public function emptyStringClearsAlt(): void {
    $this->ownerToken = $this->actor('owner');

    $imageId = $this->uploadImage($this->ownerToken, true);

    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/media/%s', $imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['alt' => 'A red bicycle'], JSON_THROW_ON_ERROR),
    );
    self::assertContains($status, [200, 204], 'Alt update failed: ' . (string) $this->client->getResponse()->getContent());

    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/media/%s', $imageId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['alt' => ''], JSON_THROW_ON_ERROR),
    );
    self::assertContains($status, [200, 204], 'Alt clear failed: ' . (string) $this->client->getResponse()->getContent());

    $detail = $this->getImageDetail($this->ownerToken, $imageId);

    self::assertSame('', $detail['media']['alt'] ?? null);
  }

  #[Test]
  public function ownerCanDeleteImageThenDetailReturnsNotFound(): void {
    $this->ownerToken = $this->actor('owner');

    $imageId = $this->uploadImage($this->ownerToken, true);

    $status = $this->apiRequest('DELETE', \sprintf('/api/media/%s', $imageId), $this->ownerToken);
    self::assertContains($status, [200, 204], 'Delete failed: ' . (string) $this->client->getResponse()->getContent());

    self::assertSame(404, $this->apiRequest('GET', \sprintf('/api/media/%s', $imageId), $this->ownerToken));
  }
}
