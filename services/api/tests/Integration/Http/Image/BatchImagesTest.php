<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class BatchImagesTest extends HttpTestCase {
  private string $ownerToken = '';

  /**
   * @param array<string, mixed> $body
   * @return array<string, mixed>
   */
  private function batch(string $method, array $body): array {
    $status = $this->apiRequest(
      $method,
      '/api/media/batch',
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode($body, JSON_THROW_ON_ERROR),
    );

    self::assertSame(200, $status, 'Batch request failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->responsePayload();
  }

  private function uploadTagged(string $tagId): string {
    $status = $this->uploadImageWithFields($this->ownerToken, ['tagIds' => [$tagId]]);
    self::assertSame(201, $status, 'Upload failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  private function isPublic(string $imageId): mixed {
    $status = $this->apiRequest('GET', \sprintf('/api/media/%s', $imageId), $this->ownerToken);
    self::assertSame(200, $status, 'Detail request failed: ' . (string) $this->client->getResponse()->getContent());

    /** @var array<string, mixed> $payload */
    $payload = $this->responsePayload();

    return $payload['isPublic'] ?? null;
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
  public function collectionOnlyReassignKeepsTags(): void {
    $this->ownerToken = $this->actor('owner');
    $tagId = $this->createTag($this->ownerToken, 'batch-tag');
    $imageId = $this->uploadTagged($tagId);
    $collectionId = $this->createCollection($this->ownerToken);

    $result = $this->batch('PUT', ['assignments' => [$imageId => ['collectionIds' => [$collectionId]]]]);

    self::assertSame([], $result['failed'] ?? null);
    self::assertSame([$imageId], $result['processed'] ?? null);
    self::assertContains($imageId, \array_column($this->dataColumn(\sprintf('/api/feeds/%s/items', $collectionId), 'resource'), 'id'));
    self::assertContains($tagId, $this->dataColumn(\sprintf('/api/media/%s/tags', $imageId), 'id'));
  }

  #[Test]
  #[Group('sc-1716')]
  public function collectionReassignKeepsAPublicImageOnExplore(): void {
    $this->ownerToken = $this->actor('owner');
    $imageId = $this->uploadImage($this->ownerToken, true);
    $collectionId = $this->createCollection($this->ownerToken);

    $result = $this->batch('PUT', ['assignments' => [$imageId => ['collectionIds' => [$collectionId]]]]);

    self::assertSame([], $result['failed'] ?? null);
    self::assertTrue($this->isPublic($imageId));
    self::assertContains($imageId, \array_column($this->dataColumn(\sprintf('/api/feeds/%s/items', $collectionId), 'resource'), 'id'));
  }
}
