<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Upload;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

final class UploadAssociationsTest extends HttpTestCase {
  private string $ownerToken = '';

  private function tagImageCount(string $tagId): int {
    $this->apiRequest('GET', \sprintf('/api/tags/%s', $tagId), $this->ownerToken);

    /** @var array{data?: array{resourceCount?: int}} $payload */
    $payload = \json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

    return $payload['data']['resourceCount'] ?? 0;
  }

  /**
   * @return array<int, array<string, mixed>>
   */
  private function listCollectionItems(string $collectionId): array {
    $this->apiRequest('GET', \sprintf('/api/feeds/%s/items', $collectionId), $this->ownerToken);

    /** @var array{data?: array<int, array<string, mixed>>} $payload */
    $payload = \json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

    return $payload['data'] ?? [];
  }

  private function imageRowCount(): int {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return (int) $entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM "media"');
  }

  private function storedFileCount(): int {
    if (!\is_dir(self::$storage)) {
      return 0;
    }

    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::$storage, \FilesystemIterator::SKIP_DOTS));

    return \iterator_count($files);
  }

  #[Test]
  #[Group('sc-1179')]
  public function uploadIntoAnotherUsersCollectionIsRejectedWithoutSideEffects(): void {
    $this->ownerToken = $this->actor('owner');
    $collectionId = $this->createCollection($this->ownerToken);

    $nonOwnerToken = $this->actor('nonOwner');

    $imagesBefore = $this->imageRowCount();
    $filesBefore = $this->storedFileCount();

    $status = $this->uploadImageWithFields($nonOwnerToken, ['collectionIds' => [$collectionId]]);

    self::assertSame(400, $status, 'Upload into a foreign collection was not rejected: ' . (string) $this->client->getResponse()->getContent());
    self::assertSame($imagesBefore, $this->imageRowCount(), 'Rejected upload persisted an image row.');
    self::assertSame($filesBefore, $this->storedFileCount(), 'Rejected upload left a stored file.');
    self::assertSame([], $this->listCollectionItems($collectionId));
  }

  #[Test]
  public function authenticatedUploadTagsImageAndAddsToCollectionWithinSameRequest(): void {
    $this->ownerToken = $this->actor('owner');

    $tagId = $this->createTag($this->ownerToken, 'association-tag');
    $collectionId = $this->createCollection($this->ownerToken);

    $this->client->request(
      'POST',
      '/api/media',
      ['tagIds' => [$tagId], 'collectionIds' => [$collectionId]],
      ['image' => $this->sampleImage()],
      ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->ownerToken],
    );

    $response = $this->client->getResponse();
    self::assertSame(201, $response->getStatusCode(), 'Upload failed: ' . (string) $response->getContent());

    $imageId = $this->extractId((string) $response->getContent());
    self::assertNotSame('', $imageId);

    self::assertSame(1, $this->tagImageCount($tagId), 'Uploaded image was not tagged.');

    $itemIds = \array_map(static fn(array $item): mixed => $item['resource']['id'] ?? null, $this->listCollectionItems($collectionId));
    self::assertContains($imageId, $itemIds, 'Uploaded image was not added to the collection.');
  }
}
