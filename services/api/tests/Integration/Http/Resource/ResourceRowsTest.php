<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1215')]
final class ResourceRowsTest extends HttpTestCase {
  private string $ownerId = '';
  private string $ownerToken = '';
  private string $nonOwnerId = '';
  private string $nonOwnerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'allowGuestUploads' => true]);
    $this->ownerId = $this->createUser('resource-owner@local.test', 'resourceowner', self::PASSWORD);
    $this->nonOwnerId = $this->createUser('resource-non-owner@local.test', 'resourcenonowner', self::PASSWORD);
    $this->ownerToken = $this->login('resourceowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('resourcenonowner', self::PASSWORD);
  }

  #[Test]
  public function everyUploadAndNewCollectionGetsOneResourceRowWithItsTypeOwnerAndCreationTime(): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $guestImageId = $this->guestImage();
    $collectionId = $this->createCollection($this->ownerToken);

    $this->assertResources([
      $imageId => ['image', $this->ownerId],
      $guestImageId => ['image', null],
      $collectionId => ['collection', $this->ownerId],
    ]);
    self::assertSame(0, (int) $this->resourceColumn($imageId, 'views'));
    self::assertSame(0, (int) $this->resourceColumn($collectionId, 'views'));
    self::assertSame($this->shownAttributes($imageId)['createdAt']['timestamp'], $this->createdAt($imageId));
  }

  #[Test]
  public function updatingAnImageOrRenamingACollectionLeavesItsResourceRowAsItWas(): void {
    $clock = self::mockTime();
    $imageId = $this->uploadImage($this->ownerToken, true);
    $collectionId = $this->createCollection($this->ownerToken);
    $before = $this->resources();
    $clock->sleep(60);

    self::assertContains($this->sendJson('PATCH', '/api/image/' . $imageId, $this->ownerToken, [
      'description' => 'changed',
      'isPublic' => false,
    ]), [200, 204]);
    self::assertContains($this->sendJson('PATCH', '/api/collection', $this->ownerToken, [
      'id' => $collectionId,
      'name' => 'renamed',
      'description' => 'changed',
    ]), [200, 204]);

    self::assertNotSame([], $before);
    self::assertSame($before, $this->resources());
  }

  #[Test]
  public function deletingAnImageOrACollectionRemovesItsResourceRowAndKeepsTheOthers(): void {
    $deletedImageId = $this->uploadImage($this->ownerToken, true);
    $keptImageId = $this->uploadImage($this->ownerToken, true);
    $containedImageId = $this->uploadImage($this->ownerToken, true);
    $deletedCollectionId = $this->createCollection($this->ownerToken);
    $emptiedCollectionId = $this->createCollection($this->ownerToken);
    $keptCollectionId = $this->createCollection($this->ownerToken);
    $this->addImageToCollection($this->ownerToken, $deletedCollectionId, $keptImageId);
    $this->addImageToCollection($this->ownerToken, $emptiedCollectionId, $containedImageId);

    self::assertContains($this->apiRequest('DELETE', '/api/image/' . $deletedImageId, $this->ownerToken), [200, 204]);
    self::assertSame(204, $this->sendJson('DELETE', '/api/collection', $this->ownerToken, ['id' => $deletedCollectionId]));
    self::assertSame(204, $this->sendJson('DELETE', '/api/collection', $this->ownerToken, [
      'id' => $emptiedCollectionId,
      'deleteImages' => true,
    ]));

    $this->assertResources([
      $keptImageId => ['image', $this->ownerId],
      $keptCollectionId => ['collection', $this->ownerId],
    ]);
  }

  #[Test]
  #[TestWith(['image', 'media'])]
  #[TestWith(['collection', 'collection'])]
  public function aTypeRowThatCannotBeStoredLeavesNoResourceRow(string $type, string $table): void {
    $connection = $this->connection();
    $connection->executeStatement(\sprintf(
      "CREATE TRIGGER fail_type_row BEFORE INSERT ON %s BEGIN SELECT RAISE(ABORT, 'injected type row failure'); END",
      $table,
    ));

    try {
      $status = $this->create($type);
    } finally {
      $connection->executeStatement('DROP TRIGGER fail_type_row');
    }

    self::assertGreaterThanOrEqual(400, $status);
    self::assertSame([], $this->resources());
  }

  #[Test]
  public function purgingAUserRemovesTheResourceRowsOfTheirImagesAndCollectionsOnly(): void {
    $adminToken = $this->bootAdmin();
    $this->uploadImage($this->ownerToken, true);
    $this->uploadImage($this->ownerToken, false);
    $this->createCollection($this->ownerToken);
    $otherImageId = $this->uploadImage($this->nonOwnerToken, true);
    $otherCollectionId = $this->createCollection($this->nonOwnerToken);
    $guestImageId = $this->guestImage();
    self::assertSame(6, \count($this->resources()));

    self::assertSame(204, $this->apiRequest('DELETE', '/api/user/' . $this->ownerId, $adminToken));

    $this->assertResources([
      $otherImageId => ['image', $this->nonOwnerId],
      $otherCollectionId => ['collection', $this->nonOwnerId],
      $guestImageId => ['image', null],
    ]);
  }

  #[Test]
  public function theViewsSortAndTheShownViewsFollowTheSharedCounter(): void {
    $lowId = $this->uploadImage($this->ownerToken, true);
    $highId = $this->uploadImage($this->ownerToken, true);
    $middleId = $this->uploadImage($this->ownerToken, true);

    foreach ([$lowId => 2, $highId => 30, $middleId => 9] as $id => $views) {
      self::assertSame(1, $this->connection()->executeStatement('UPDATE resource SET views = ? WHERE uuid = ?', [$views, $id]));
    }

    self::assertSame(200, $this->apiRequest('GET', '/api/image/public/' . $lowId . '.png', $this->nonOwnerToken));

    self::assertSame([$highId => 30, $middleId => 9, $lowId => 3], $this->listedByViews('desc'));
    self::assertSame([$lowId => 3, $middleId => 9, $highId => 30], $this->listedByViews('asc'));
    self::assertSame(30, $this->shownAttributes($highId)['views']);
  }

  /**
   * @return array<string, int>
   */
  private function listedByViews(string $order): array {
    $this->forgetLoadedRows();
    self::assertSame(200, $this->apiRequest('GET', '/api/images?orderBy=attributes.views&order=' . $order, $this->ownerToken));

    /** @var array{data: list<array{id: string, attributes: array{views: int}}>} $payload */
    $payload = $this->responsePayload();
    $listed = [];

    foreach ($payload['data'] as $row) {
      $listed[$row['id']] = $row['attributes']['views'];
    }

    return $listed;
  }

  /**
   * @return array{createdAt: array{timestamp: int}, views: int}
   */
  private function shownAttributes(string $imageId): array {
    $this->forgetLoadedRows();
    self::assertSame(200, $this->apiRequest('GET', '/api/images/by-id?uuid[]=' . $imageId, $this->ownerToken));

    /** @var array{data: list<array{attributes: array{createdAt: array{timestamp: int}, views: int}}>} $payload */
    $payload = $this->responsePayload();
    self::assertCount(1, $payload['data']);

    return $payload['data'][0]['attributes'];
  }

  private function createdAt(string $id): int {
    $createdAt = $this->resourceColumn($id, 'created_at');
    self::assertIsString($createdAt);

    return new \DateTimeImmutable($createdAt, new \DateTimeZone('UTC'))->getTimestamp();
  }

  private function create(string $type): int {
    if ($type === 'collection') {
      return $this->sendJson('POST', '/api/collection', $this->ownerToken, ['name' => 'refused']);
    }

    return $this->uploadImageWithFields($this->ownerToken, []);
  }

  private function guestImage(): string {
    $this->client->request('POST', '/api/upload', ['isPublic' => 'true'], ['image' => $this->sampleImage()]);
    self::assertContains($this->client->getResponse()->getStatusCode(), [200, 201]);

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  /**
   * @param array<string, array{string, ?string}> $expected
   */
  private function assertResources(array $expected): void {
    \ksort($expected);
    $rows = [];

    foreach ($expected as $id => [$type, $ownerId]) {
      $rows[] = ['uuid' => $id, 'type' => $type, 'user_id' => $ownerId];
    }

    self::assertSame(
      $rows,
      \array_map(
        static fn (array $row): array => ['uuid' => $row['uuid'], 'type' => $row['type'], 'user_id' => $row['user_id']],
        $this->resources(),
      ),
    );
    $stored = $this->connection()->fetchFirstColumn('SELECT uuid FROM media UNION ALL SELECT uuid FROM "collection" ORDER BY uuid');
    self::assertSame(\array_column($rows, 'uuid'), $stored);
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function resources(): array {
    return $this->connection()->fetchAllAssociative('SELECT uuid, type, user_id, views, created_at FROM resource ORDER BY uuid');
  }

  private function forgetLoadedRows(): void {
    $this->entityManager()->clear();
  }

  private function connection(): Connection {
    return $this->entityManager()->getConnection();
  }

  private function entityManager(): EntityManagerInterface {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager;
  }
}
