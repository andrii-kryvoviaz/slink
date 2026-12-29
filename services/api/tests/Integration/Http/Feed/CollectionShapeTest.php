<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
final class CollectionShapeTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesListing;

  private const string FEED = '/api/feeds/explore/items';

  private string $ownerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $this->createUser('collection-shape-owner@local.test', 'collectionshapeowner', self::PASSWORD);
    $this->ownerToken = $this->login('collectionshapeowner', self::PASSWORD);
  }

  #[Test]
  public function aCollectionInExploreCarriesItsDescriptionAndUpdateTime(): void {
    $this->database();
    $collectionId = $this->createCollection($this->ownerToken);
    $this->addToExplore($this->ownerToken, $collectionId);
    $this->database();
    self::assertSame(200, $this->sendJson('PATCH', \sprintf('/api/collections/%s', $collectionId), $this->ownerToken, [
            'name' => 'functional-collection',
      'description' => 'a described collection',
    ]));
    $this->database();

    $items = $this->listing(self::FEED, $this->ownerToken)['data'];
    $row = $this->resourceByCollection($items, $collectionId);

    self::assertSame('collection', $row['type']);
    self::assertSame('a described collection', $row['description']);
    self::assertIsArray($row['updatedAt']);
  }

  /**
   * @param list<array<string, mixed>> $items
   * @return array<string, mixed>
   */
  private function resourceByCollection(array $items, string $collectionId): array {
    foreach ($items as $item) {
      if (($item['resource']['id'] ?? null) === $collectionId) {
        return $item['resource'];
      }
    }

    self::fail('The collection is not listed in explore.');
  }
}
