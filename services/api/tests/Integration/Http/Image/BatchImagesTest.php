<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class BatchImagesTest extends HttpTestCase {
  private string $ownerToken = '';

  private function bootOwner(): void {
    $this->createUser('batch-owner@local.test', 'batchowner', self::PASSWORD);
    $this->ownerToken = $this->login('batchowner', self::PASSWORD);
  }

  /**
   * @param array<string, mixed> $body
   * @return array<string, mixed>
   */
  private function batch(string $method, array $body): array {
    $status = $this->apiRequest(
      $method,
      '/api/images/batch',
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode($body, JSON_THROW_ON_ERROR),
    );

    self::assertSame(200, $status, 'Batch request failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->responsePayload();
  }

  private function createTag(string $name): string {
    $status = $this->apiRequest(
      'POST',
      '/api/tags',
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['name' => $name], JSON_THROW_ON_ERROR),
    );

    self::assertContains($status, [200, 201], 'Create tag failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  private function uploadTagged(string $tagId): string {
    $status = $this->uploadImageWithFields($this->ownerToken, ['tagIds' => [$tagId]]);
    self::assertSame(201, $status, 'Upload failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  private function isPublic(string $imageId): mixed {
    $status = $this->apiRequest('GET', \sprintf('/api/image/%s/detail', $imageId), $this->ownerToken);
    self::assertSame(200, $status, 'Detail request failed: ' . (string) $this->client->getResponse()->getContent());

    /** @var array{data?: array<string, mixed>} $payload */
    $payload = $this->responsePayload();

    return $payload['data']['isPublic'] ?? null;
  }

  /**
   * @return list<mixed>
   */
  private function dataColumn(string $path, string $column): array {
    $status = $this->apiRequest('GET', $path, $this->ownerToken);
    self::assertSame(200, $status, 'Read failed: ' . (string) $this->client->getResponse()->getContent());

    $items = $this->responsePayload()['data'] ?? [];

    return \array_column(\is_array($items) ? $items : [], $column);
  }

  #[Test]
  public function booleanIsPublicPublishesPrivateImage(): void {
    $this->bootOwner();
    $imageId = $this->uploadImage($this->ownerToken, false);

    $result = $this->batch('PATCH', ['imageIds' => [$imageId], 'isPublic' => true]);

    self::assertSame([], $result['failed'] ?? null);
    self::assertTrue($this->isPublic($imageId));
  }

  #[Test]
  public function collectionOnlyReassignKeepsTags(): void {
    $this->bootOwner();
    $tagId = $this->createTag('batch-tag');
    $imageId = $this->uploadTagged($tagId);
    $collectionId = $this->createCollection($this->ownerToken);

    $result = $this->batch('PUT', ['assignments' => [$imageId => ['collectionIds' => [$collectionId]]]]);

    self::assertSame([], $result['failed'] ?? null);
    self::assertSame([$imageId], $result['processed'] ?? null);
    self::assertContains($imageId, $this->dataColumn(\sprintf('/api/collection/%s/items', $collectionId), 'itemId'));
    self::assertContains($tagId, $this->dataColumn(\sprintf('/api/images/%s/tags', $imageId), 'id'));
  }
}
