<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Collection;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Collection\Domain\Collection;
use Slink\Collection\Domain\Repository\CollectionStoreRepositoryInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Console\Boot\RollsBackToPreviousRelease;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1178')]
final class CollectionStoreUpgradeTest extends HttpTestCase {
  use RollsBackToPreviousRelease;

  private string $ownerId = '';
  private string $ownerToken = '';
  private string $collectionId = '';
  private string $firstImageId = '';
  private string $secondImageId = '';

  protected function setUp(): void {
    parent::setUp();

    $this->ownerId = $this->createUser('collection-upgrade-owner@local.test', 'collectionupgradeowner', self::PASSWORD);
    $this->ownerToken = $this->login('collectionupgradeowner', self::PASSWORD);
    $this->collectionId = $this->createCollection($this->ownerToken);
    $this->firstImageId = $this->uploadImage($this->ownerToken, false);
    $this->secondImageId = $this->uploadImage($this->ownerToken, false);

    $this->rollBackToPreviousRelease();
    $this->seedPreviousReleaseItems();
    $this->bootApplicationOnPreviousReleaseDatabase();
  }

  private function seedPreviousReleaseItems(): void {
    foreach ([$this->firstImageId, $this->secondImageId] as $index => $imageId) {
      $this->entityManager()->getConnection()->insert('collection_item', [
        'uuid' => ID::generate()->toString(),
        'collection_id' => $this->collectionId,
        'item_id' => $imageId,
        'item_type' => 'image',
        'position' => $index + 1,
        'added_at' => '2025-01-01 00:00:00',
      ]);
    }
  }

  #[Test]
  public function aCollectionFromThePreviousReleaseReloadsItsRowAndItems(): void {
    $collection = $this->reloaded();

    self::assertSame('functional-collection', $collection->getName()->toString());
    self::assertSame($this->ownerId, $collection->getUserId()->toString());
    self::assertSame([$this->firstImageId, $this->secondImageId], $this->itemIdsOf($collection));
  }

  #[Test]
  public function aCollectionFromThePreviousReleaseIsListedAndServesItsItems(): void {
    self::assertSame(200, $this->apiRequest('GET', '/api/collections', $this->ownerToken));
    self::assertStringContainsString($this->collectionId, (string) $this->client->getResponse()->getContent());
    self::assertSame(
      200,
      $this->apiRequest('GET', \sprintf('/api/feeds/%s/items', $this->collectionId), $this->ownerToken),
    );
    self::assertStringContainsString($this->firstImageId, (string) $this->client->getResponse()->getContent());
  }

  #[Test]
  public function aCollectionFromThePreviousReleaseRenames(): void {
    self::assertContains($this->rename('renamed after upgrade'), [200, 204]);

    self::assertSame('renamed after upgrade', $this->reloaded()->getName()->toString());
  }

  #[Test]
  public function aCollectionFromThePreviousReleaseReorders(): void {
    self::assertContains(
      $this->sendJson(
        'PATCH',
        \sprintf('/api/feeds/%s/items/%s', $this->collectionId, $this->feedItemOf($this->secondImageId)),
        $this->ownerToken,
        ['after' => $this->feedItemOf($this->firstImageId)],
      ),
      [200, 204],
    );

    self::assertSame([$this->secondImageId, $this->firstImageId], $this->itemIdsOf($this->reloaded()));
  }

  #[Test]
  public function aCollectionFromThePreviousReleaseTakesAndLosesItems(): void {
    $thirdImageId = $this->uploadImage($this->ownerToken, false);

    $this->clearEntityManager();
    $this->addImageToCollection($this->ownerToken, $this->collectionId, $thirdImageId);
    $this->clearEntityManager();
    $removed = $this->sendJson(
      'DELETE',
      \sprintf('/api/feeds/%s/items', $this->collectionId),
      $this->ownerToken,
      ['resourceIds' => [$this->firstImageId]],
    );

    self::assertSame(200, $removed);
    self::assertSame([$this->secondImageId, $thirdImageId], $this->itemIdsOf($this->reloaded()));
  }

  #[Test]
  public function aCollectionFromThePreviousReleaseDeletesOnceThenAnswersNotFound(): void {
    self::assertSame(204, $this->deleteCollection());
    self::assertSame(0, $this->countRowsByColumn('collection', 'uuid', $this->collectionId));
    self::assertSame(404, $this->deleteCollection());
  }

  #[Test]
  public function aCollectionStoredWithEscapedTextBeyondTheLimitsStillLoadsAndMutates(): void {
    $rawName = \str_repeat('&', 60);
    $escapedName = \str_repeat('&amp;', 60);
    $escapedDescription = \str_repeat('&#039;', 150);
    $this->entityManager()->getConnection()->executeStatement(
      'UPDATE "collection" SET name = ?, description = ? WHERE uuid = ?',
      [$escapedName, $escapedDescription, $this->collectionId],
    );
    $thirdImageId = $this->uploadImage($this->ownerToken, false);

    $loaded = $this->reloaded();
    self::assertSame($escapedName, $loaded->getName()->toString());
    self::assertSame($escapedDescription, $loaded->getDescription()->toString());

    $this->clearEntityManager();
    $this->addImageToCollection($this->ownerToken, $this->collectionId, $thirdImageId);
    self::assertSame([$this->firstImageId, $this->secondImageId, $thirdImageId], $this->itemIdsOf($this->reloaded()));

    $this->clearEntityManager();
    $removed = $this->sendJson(
      'DELETE',
      \sprintf('/api/feeds/%s/items', $this->collectionId),
      $this->ownerToken,
      ['resourceIds' => [$thirdImageId]],
    );
    self::assertSame(200, $removed);

    self::assertContains($this->rename($rawName), [200, 204]);
    self::assertSame($rawName, $this->reloaded()->getName()->toString());
    self::assertSame('', $this->reloaded()->getDescription()->toString());
  }

  #[Test]
  public function viewBackedCollectionsAndUsersWorkSideBySideAfterBoot(): void {
    self::assertSame(204, $this->updateDisplayName($this->ownerToken, 'Renamed Owner'));

    $newCollectionId = $this->createCollection($this->ownerToken);

    self::assertContains($this->rename('renamed after upgrade'), [200, 204]);
    self::assertSame('renamed after upgrade', $this->reloaded()->getName()->toString());
  }

  private function rename(string $name): int {
    $this->clearEntityManager();

    return $this->apiRequest(
      'PATCH',
      \sprintf('/api/collections/%s', $this->collectionId),
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['name' => $name, 'description' => ''], JSON_THROW_ON_ERROR),
    );
  }

  private function deleteCollection(): int {
    $this->clearEntityManager();

    return $this->apiRequest(
      'DELETE',
      \sprintf('/api/collections/%s', $this->collectionId),
      $this->ownerToken,
    );
  }

  private function reloaded(): Collection {
    $this->clearEntityManager();

    /** @var CollectionStoreRepositoryInterface $store */
    $store = static::getContainer()->get(CollectionStoreRepositoryInterface::class);

    return $store->get(ID::fromString($this->collectionId));
  }

  /**
   * @return list<string>
   */
  private function itemIdsOf(Collection $collection): array {
    return $this->entityManager()->getConnection()->fetchFirstColumn(
      'SELECT resource_id FROM "item" WHERE root_id = ? AND resource_id IS NOT NULL ORDER BY position ASC',
      [$collection->aggregateRootId()->toString()],
    );
  }

  private function feedItemOf(string $imageId): string {
    return $this->entityManager()->getConnection()->fetchOne(
      'SELECT uuid FROM "item" WHERE root_id = ? AND resource_id = ?',
      [$this->collectionId, $imageId],
    );
  }

  private function entityManager(): EntityManagerInterface {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager;
  }

  private function clearEntityManager(): void {
    $this->entityManager()->clear();
  }
}
