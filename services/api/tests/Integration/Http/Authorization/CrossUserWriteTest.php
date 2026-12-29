<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Authorization;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1227')]
final class CrossUserWriteTest extends HttpTestCase {
  private string $ownerToken = '';
  private string $otherToken = '';
  private string $adminToken = '';

  private function bootActors(): void {
    $this->createUser('writer-owner@local.test', 'writerowner', self::PASSWORD);
    $this->createUser('writer-other@local.test', 'writerother', self::PASSWORD);
    $adminId = $this->createUser('writer-admin@local.test', 'writeradmin', self::PASSWORD);
    $this->grantAdmin($adminId);

    $this->ownerToken = $this->login('writerowner', self::PASSWORD);
    $this->otherToken = $this->login('writerother', self::PASSWORD);
    $this->adminToken = $this->login('writeradmin', self::PASSWORD);
  }

  private function patchImage(string $token, string $imageId): int {
    return $this->apiRequest(
      'PATCH',
      \sprintf('/api/media/%s', $imageId),
      $token,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['description' => 'hijacked', 'isPublic' => true], JSON_THROW_ON_ERROR),
    );
  }

  #[Test]
  public function nonOwnerCannotDeleteImage(): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, true);

    self::assertSame(403, $this->apiRequest('DELETE', \sprintf('/api/media/%s', $image), $this->otherToken));
  }

  #[Test]
  public function nonOwnerCannotUpdateImage(): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, true);

    self::assertSame(403, $this->patchImage($this->otherToken, $image));
  }

  #[Test]
  public function nonOwnerCannotAddItemToCollection(): void {
    $this->bootActors();
    $collection = $this->createCollection($this->ownerToken);
    $image = $this->uploadImage($this->otherToken, false);

    self::assertSame(403, $this->sendJson(
      'POST',
      \sprintf('/api/feeds/%s/items', $collection),
      $this->otherToken,
      ['resourceIds' => [$image]],
    ));
  }

  #[Test]
  #[TestWith(['PATCH'])]
  #[TestWith(['DELETE'])]
  public function anAdminCannotAskToModerateThroughTheOwnerRoute(string $method): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, true);

    self::assertSame(403, $this->sendJson(
      $method,
      \sprintf('/api/media/%s', $image),
      $this->adminToken,
      ['description' => 'hijacked', 'right' => 'resource.moderate'],
    ));
  }

  #[Test]
  public function nonAdminCannotUseAdminImageDelete(): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, true);

    self::assertSame(403, $this->apiRequest(
      'DELETE',
      \sprintf('/api/admin/media/%s', $image),
      $this->otherToken,
      ['CONTENT_TYPE' => 'application/json'],
      '{}',
    ));
  }

  private function maxSize(): mixed {
    $status = $this->apiRequest('GET', '/api/settings', $this->adminToken);
    self::assertSame(200, $status, 'Read settings failed: ' . (string) $this->client->getResponse()->getContent());

    /** @var array{media?: array<string, mixed>} $payload */
    $payload = $this->responsePayload();

    return $payload['media']['maxSize'] ?? null;
  }

  #[Test]
  public function nonAdminCannotSaveSettings(): void {
    $this->bootActors();
    $before = $this->maxSize();
    self::assertIsString($before);
    self::assertNotSame('7M', $before);

    self::assertSame(403, $this->apiRequest(
      'POST',
      '/api/settings',
      $this->otherToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['category' => 'media', 'settings' => ['maxSize' => '7M']], JSON_THROW_ON_ERROR),
    ), (string) $this->client->getResponse()->getContent());

    self::assertSame($before, $this->maxSize());
  }

  #[Test]
  public function adminCanDeleteAnyImageViaAdminRoute(): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, true);

    self::assertContains($this->apiRequest(
      'DELETE',
      \sprintf('/api/admin/media/%s', $image),
      $this->adminToken,
      ['CONTENT_TYPE' => 'application/json'],
      '{}',
    ), [200, 204]);
    self::assertSame(404, $this->apiRequest('GET', \sprintf('/api/media/%s', $image), $this->ownerToken));
  }

  #[Test]
  public function nonOwnerCannotPublishShare(): void {
    $this->bootActors();
    $image = $this->uploadImage($this->ownerToken, false);
    $share = $this->createImageShare($this->ownerToken, $image);

    self::assertSame(403, $this->apiRequest('PUT', \sprintf('/api/share/%s/publish', $share), $this->otherToken));

    self::assertSame(200, $this->apiRequest('GET', '/api/shares', $this->ownerToken));
    self::assertSame([], $this->responsePayload()['data'] ?? null);
  }
}
