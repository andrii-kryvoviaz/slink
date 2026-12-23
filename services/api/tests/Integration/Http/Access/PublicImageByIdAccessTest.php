<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Access;

use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class PublicImageByIdAccessTest extends HttpTestCase {
  private string $ownerToken = '';

  private function url(string $imageId): string {
    return \sprintf('/api/image/%s/public', $imageId);
  }

  private function sharedImage(): string {
    $image = $this->uploadImage($this->ownerToken, false);
    $share = $this->createImageShare($this->ownerToken, $image);
    $this->publishShare($this->ownerToken, $share);

    return $image;
  }

  #[Test]
  public function anonymousCanReadPublicImageMetadataWithoutShare(): void {
    $this->setAccessSettings([
      'allowUnauthenticatedAccess' => true,
      'requireAuthForMediaShares' => false,
    ]);
    $this->ownerToken = $this->actor('owner');
    $image = $this->uploadImage($this->ownerToken, true);

    $status = $this->apiRequest(
      'PATCH',
      \sprintf('/api/image/%s', $image),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['alt' => 'A public cat', 'description' => 'public caption', 'isPublic' => true], JSON_THROW_ON_ERROR),
    );
    self::assertContains($status, [200, 204], 'Update failed: ' . (string) $this->client->getResponse()->getContent());

    self::assertSame(200, $this->apiRequest('GET', $this->url($image)));

    $data = $this->responsePayload()['data'];

    self::assertIsArray($data);
    self::assertArrayNotHasKey('tags', $data);
    self::assertFalse($data['isBookmarked']);
    self::assertSame('A public cat', $data['attributes']['alt'] ?? null);
    self::assertSame('public caption', $data['attributes']['caption'] ?? null);
    self::assertArrayNotHasKey('description', $data['attributes']);
  }

  #[Test]
  public function anonymousCannotReadPublishedShareMetadataWhenGuestViewEnabled(): void {
    $this->setAccessSettings([
      'allowUnauthenticatedAccess' => true,
      'requireAuthForMediaShares' => false,
    ]);
    $this->ownerToken = $this->actor('owner');
    $image = $this->sharedImage();

    self::assertSame(404, $this->apiRequest('GET', $this->url($image)));
  }

  #[Test]
  public function anonymousCannotReadPublishedShareMetadataWhenGuestViewDisabled(): void {
    $this->setAccessSettings([
      'allowUnauthenticatedAccess' => false,
      'requireAuthForMediaShares' => false,
    ]);
    $this->ownerToken = $this->actor('owner');
    $image = $this->sharedImage();

    self::assertSame(401, $this->apiRequest('GET', $this->url($image)));
  }

  #[Test]
  public function anonymousCannotReadMetadataWithoutPublishedShare(): void {
    $this->setAccessSettings([
      'allowUnauthenticatedAccess' => true,
      'requireAuthForMediaShares' => false,
    ]);
    $this->ownerToken = $this->actor('owner');
    $image = $this->uploadImage($this->ownerToken, false);

    self::assertSame(404, $this->apiRequest('GET', $this->url($image)));
  }

  #[Test]
  public function anonymousCannotReadMetadataForUnpublishedShare(): void {
    $this->setAccessSettings([
      'allowUnauthenticatedAccess' => true,
      'requireAuthForMediaShares' => false,
    ]);
    $this->ownerToken = $this->actor('owner');

    $image = $this->uploadImage($this->ownerToken, false);
    $this->createImageShare($this->ownerToken, $image);

    self::assertSame(404, $this->apiRequest('GET', $this->url($image)));
  }

  #[Test]
  public function ownerReadsOwnImageMetadataWhenGuestViewDisabled(): void {
    $this->setAccessSettings([
      'allowUnauthenticatedAccess' => false,
      'requireAuthForMediaShares' => false,
    ]);
    $this->ownerToken = $this->actor('owner');
    $image = $this->uploadImage($this->ownerToken, true);

    self::assertSame(200, $this->apiRequest('GET', $this->url($image), $this->ownerToken));
  }
}
