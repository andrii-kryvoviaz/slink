<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Console\Boot\RollsBackToPreviousRelease;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1215')]
final class ResourceUpgradeTest extends HttpTestCase {
  use RollsBackToPreviousRelease;

  private string $ownerId = '';
  private string $ownerToken = '';
  private string $adminToken = '';
  private string $imageId = '';
  private string $privateImageId = '';
  private string $guestImageId = '';
  private string $collectionId = '';

  /** @var array<string, mixed> */
  private array $served = [];

  protected function setUp(): void {
    parent::setUp();

    self::mockTime();
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'allowGuestUploads' => true]);
    $this->ownerId = $this->createUser('legacy-owner@local.test', 'legacyowner', self::PASSWORD);
    $this->ownerToken = $this->login('legacyowner', self::PASSWORD);
    $this->adminToken = $this->bootAdmin();
    $this->imageId = $this->uploadImage($this->ownerToken, true);
    $this->privateImageId = $this->uploadImage($this->ownerToken, false);
    $this->guestImageId = $this->guestImage();
    $this->collectionId = $this->createCollection($this->ownerToken);
    $this->addImageToCollection($this->ownerToken, $this->collectionId, $this->imageId);
    $this->publishShare($this->ownerToken, $this->createImageShare($this->ownerToken, $this->imageId));
    $this->view($this->guestImageId);
    $this->view($this->guestImageId);
    $this->view($this->imageId);
    $this->connection()->executeStatement("UPDATE item SET uuid = resource_id WHERE root_id = (SELECT uuid FROM feed WHERE type = 'explore')");
    $this->served = $this->responses();
    $membership = $this->connection()->fetchAssociative('SELECT uuid, position, added_at FROM item WHERE root_id = ?', [$this->collectionId]);
    self::assertIsArray($membership);

    $this->rollBackToPreviousRelease();
    $this->connection()->insert('collection_item', [
      'uuid' => $membership['uuid'],
      'collection_id' => $this->collectionId,
      'item_id' => $this->imageId,
      'item_type' => 'image',
      'position' => \sprintf('%.6F', (float) $membership['position']),
      'added_at' => $membership['added_at'],
    ]);
    $this->bootApplicationOnPreviousReleaseDatabase();
  }

  #[Test]
  public function guestAndUnlicensedImagesFromThePreviousReleaseAreServedAsBefore(): void {
    self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM media WHERE license IS NOT NULL'));

    self::assertSame($this->served, $this->responses());
    self::assertSame(
      ['image', null, 2],
      [
        $this->resourceColumn($this->guestImageId, 'type'),
        $this->resourceColumn($this->guestImageId, 'user_id'),
        (int) $this->resourceColumn($this->guestImageId, 'views'),
      ],
    );
    self::assertSame(
      ['image', $this->ownerId, 1],
      [
        $this->resourceColumn($this->imageId, 'type'),
        $this->resourceColumn($this->imageId, 'user_id'),
        (int) $this->resourceColumn($this->imageId, 'views'),
      ],
    );
    self::assertSame('collection', $this->resourceColumn($this->collectionId, 'type'));
    self::assertSame(4, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM resource'));
  }

  #[Test]
  public function migratedImagesAndCollectionsAreCountedAndDeletedThroughTheirResourceRow(): void {
    $this->view($this->guestImageId);
    self::assertSame(3, (int) $this->resourceColumn($this->guestImageId, 'views'));

    $this->forgetLoadedRows();
    self::assertContains($this->apiRequest('DELETE', '/api/media/' . $this->privateImageId, $this->ownerToken), [200, 204]);
    $this->forgetLoadedRows();
    self::assertSame(204, $this->sendJson('DELETE', \sprintf('/api/collections/%s', $this->collectionId), $this->ownerToken));

    self::assertEqualsCanonicalizing(
      [$this->imageId, $this->guestImageId],
      $this->connection()->fetchFirstColumn('SELECT uuid FROM resource'),
    );
  }

  /**
   * @return array<string, mixed>
   */
  private function responses(): array {
    $requests = [
      'explore' => ['/api/feeds/explore/items', $this->ownerToken],
      'media by views' => ['/api/media?orderBy=views', $this->ownerToken],
      'explore by owner' => ['/api/feeds/explore/items?searchBy=user&searchTerm=legacyowner', $this->ownerToken],
      'history' => ['/api/media', $this->ownerToken],
      'owned image' => [\sprintf('/api/media/%s', $this->imageId), $this->ownerToken],
      'private image' => [\sprintf('/api/media/%s', $this->privateImageId), $this->ownerToken],
      'guest image' => [\sprintf('/api/media/%s', $this->guestImageId), $this->ownerToken],
      'collections' => ['/api/collections', $this->ownerToken],
      'collection items' => [\sprintf('/api/feeds/%s/items', $this->collectionId), $this->ownerToken],
      'shares' => ['/api/shares', $this->ownerToken],
      'image analytics' => ['/api/analytics/media', $this->adminToken],
    ];
    $responses = [];

    foreach ($requests as $name => [$path, $token]) {
      $this->forgetLoadedRows();
      $status = $this->apiRequest('GET', $path, $token);
      self::assertSame(200, $status, $name . ': ' . (string) $this->client->getResponse()->getContent());
      $responses[$name] = $this->responsePayload();
    }

    return $responses;
  }

  private function view(string $imageId): void {
    $this->forgetLoadedRows();
    self::assertSame(200, $this->apiRequest('GET', '/api/media/public/' . $imageId . '.png'));
  }

  private function guestImage(): string {
    $this->client->request('POST', '/api/media', ['isPublic' => 'true'], ['image' => $this->sampleImage()]);
    self::assertContains($this->client->getResponse()->getStatusCode(), [200, 201]);

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  private function forgetLoadedRows(): void {
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
    $entityManager->clear();
  }
}
