<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1222')]
final class ExploreListingTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesExplore;
  use DrivesFeeds;
  use DrivesListing;

  private const string FEED = '/api/feeds/explore/items';

  private string $ownerId = '';
  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->ownerId = $this->createUser('explore-list-owner@local.test', 'explorelistowner', self::PASSWORD);
    $this->createUser('explore-list-non-owner@local.test', 'explorelistnonowner', self::PASSWORD);
    $this->ownerToken = $this->login('explorelistowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('explorelistnonowner', self::PASSWORD);
  }

  private function image(bool $isPublic = true): string {
    $this->database();

    return $this->uploadImage($this->ownerToken, $isPublic);
  }

  private function exploreRoot(): string {
    return (string) $this->database()->fetchOne("SELECT uuid FROM feed WHERE type = 'explore'");
  }

  #[Test]
  public function theFeedListsPublicImagesNewestCreatedFirst(): void {
    $clock = self::mockTime();
    $first = $this->image();
    $clock->sleep(2);
    $this->image(false);
    $clock->sleep(2);
    $second = $this->uploadImage($this->nonOwnerToken, true);
    $clock->sleep(2);
    $third = $this->image();

    $listing = $this->listing(self::FEED, $this->ownerToken);

    self::assertSame([$third, $second, $first], $this->resourceIds($listing['data']));
    self::assertArrayNotHasKey('next', $listing['meta']);
  }

  #[Test]
  public function anImageMadePublicLaterIsListedByTheTimeItWasAdded(): void {
    $clock = self::mockTime();
    $early = $this->image(false);
    $clock->sleep(2);
    $late = $this->image();
    $clock->sleep(2);
    $this->addToExplore($this->ownerToken, $early);

    self::assertSame([$early, $late], $this->resourceIds($this->listing(self::FEED, $this->ownerToken)['data']));
  }

  #[Test]
  public function anItemCarriesTheImageInTheResourceShape(): void {
    $imageId = $this->image();
    $this->describe($this->ownerToken, $imageId, 'evening light');

    $items = $this->listing(self::FEED, $this->nonOwnerToken)['data'];

    self::assertCount(1, $items);
    self::assertEqualsCanonicalizing(['id', 'position', 'addedAt', 'resource'], \array_keys($items[0]));
    self::assertSame($this->itemOf($this->exploreRoot(), $imageId), $items[0]['id']);
    self::assertNotNull($items[0]['position']);
    self::assertNotNull($items[0]['addedAt']);
    self::assertIsArray($items[0]['resource']);
    $this->assertImageResource($items[0]['resource'], $imageId, $this->ownerId, true);
    self::assertSame('evening light', $items[0]['resource']['description']);
    self::assertSame(0, $items[0]['resource']['views']);
    self::assertSame(0, $items[0]['resource']['bookmarkCount']);
    self::assertFalse($items[0]['resource']['isBookmarked']);
  }

  #[Test]
  #[TestWith([null], 'none stored')]
  #[TestWith(['retired-license'], 'unknown value stored')]
  public function anImageWithoutAKnownLicenseCarriesTheDefaultOne(?string $stored): void {
    $imageId = $this->image();
    $this->database()->executeStatement('UPDATE media SET license = ? WHERE uuid = ?', [$stored, $imageId]);

    $items = $this->listing(self::FEED, $this->nonOwnerToken)['data'];

    self::assertCount(1, $items);
    self::assertIsArray($items[0]['resource']);
    self::assertSame('all-rights-reserved', $items[0]['resource']['media']['license']['id']);
    self::assertSame($stored, $this->database()->fetchOne('SELECT license FROM media WHERE uuid = ?', [$imageId]));
  }

  /**
   * @param list<string> $expected
   */
  #[Test]
  #[TestWith(['searchBy=description&searchTerm=harbour', ['untagged', 'hashtag']])]
  #[TestWith(['searchBy=hashtag&searchTerm=harbour', ['hashtag']])]
  #[TestWith(['searchBy=user&searchTerm=explorelistnonowner', ['foreign']])]
  #[TestWith(['tagIds[]={boats}', ['foreign', 'untagged', 'hashtag']])]
  #[TestWith(['tagIds[]={boats}&tagIds[]={dawn}&requireAllTags=1', ['foreign', 'untagged', 'hashtag']])]
  public function searchAndTagFiltersGiveTheSameImagesAsTheImageList(string $query, array $expected): void {
    $clock = self::mockTime();
    $images = ['hashtag' => $this->image()];
    $clock->sleep(2);
    $images['untagged'] = $this->image();
    $clock->sleep(2);
    $images['foreign'] = $this->uploadImage($this->nonOwnerToken, true);
    $this->describe($this->ownerToken, $images['hashtag'], 'quiet #harbour morning');
    $this->describe($this->ownerToken, $images['untagged'], 'the harbour at noon');
    $boats = $this->createTag($this->ownerToken, 'boats');
    $dawn = $this->createTag($this->ownerToken, 'dawn');
    $this->tag($this->ownerToken, $images['hashtag'], $boats);
    $this->tag($this->ownerToken, $images['hashtag'], $dawn);
    $this->tag($this->ownerToken, $images['untagged'], $boats);

    $items = $this->listing(self::FEED . '?' . \strtr($query, ['{boats}' => $boats, '{dawn}' => $dawn]), $this->ownerToken)['data'];

    self::assertSame(
      \array_map(static fn (string $name): string => $images[$name], $expected),
      $this->resourceIds($items),
    );
  }

  #[Test]
  public function theFeedMixesEveryTypeAndTheTypeFilterNarrowsIt(): void {
    $clock = self::mockTime();
    $imageId = $this->image();
    $clock->sleep(2);
    $collectionId = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, $collectionId, $this->image(false));
    $this->insertExploreItem($collectionId);

    $mixed = $this->listing(self::FEED, $this->nonOwnerToken)['data'];

    self::assertSame([$collectionId, $imageId], $this->resourceIds($mixed));
    $collection = $mixed[0]['resource'];
    self::assertIsArray($collection);
    self::assertSame('collection', $collection['type']);
    self::assertSame($this->ownerId, $collection['owner']['id'] ?? null);
    self::assertTrue($collection['isPublic']);
    self::assertArrayNotHasKey('media', $collection);
    self::assertIsArray($collection['collection']);
    self::assertSame('functional-collection', $collection['collection']['name']);
    self::assertSame(1, $collection['collection']['itemCount']);
    self::assertIsString($collection['collection']['coverUrl']);
    self::assertSame('image', $mixed[1]['resource']['type'] ?? null);

    foreach ([
      'type[]=image' => [$imageId],
      'type[]=collection' => [$collectionId],
      'type[]=video' => [],
      'type[]=image&type[]=collection' => [$collectionId, $imageId],
    ] as $query => $expected) {
      self::assertSame(
        $expected,
        $this->resourceIds($this->listing(self::FEED . '?' . $query, $this->nonOwnerToken)['data']),
        $query,
      );
    }
  }

  #[Test]
  public function anUnknownTypeIsRejectedLikeAnyInvalidQueryValue(): void {
    $this->image();

    self::assertSame(404, $this->sendJson('GET', self::FEED . '?type[]=audio', $this->ownerToken));
    $properties = $this->violatedProperties();
    self::assertCount(1, $properties);
    self::assertIsString($properties[0]);
    self::assertStringStartsWith('type', $properties[0]);
  }

  #[Test]
  public function theViewsOfAnItemComeFromTheResource(): void {
    $imageId = $this->image();
    $collectionId = $this->createCollection($this->ownerToken);
    $this->insertExploreItem($collectionId);
    $this->setViews($imageId, 7);
    $this->setViews($collectionId, 3);

    $resources = \array_column($this->listing(self::FEED, $this->ownerToken)['data'], 'resource');

    self::assertEquals(
      [$imageId => 7, $collectionId => 3],
      \array_column($resources, 'views', 'id'),
    );
  }

  #[Test]
  public function followingNextReturnsEachItemOnceAndKeepsTheFilters(): void {
    $clock = self::mockTime();
    $expected = [];

    for ($index = 0; $index < 5; $index++) {
      $imageId = $this->image();
      $this->describe($this->ownerToken, $imageId, 'harbour ' . $index);
      \array_unshift($expected, $imageId);
      $clock->sleep(2);
      $this->image();
      $clock->sleep(2);
    }

    $pages = $this->pages(self::FEED . '?limit=2&searchBy=description&searchTerm=harbour&type[]=image', $this->ownerToken);

    self::assertSame([2, 2, 1], $this->sizes($pages));
    self::assertSame($expected, $this->resourceIds($this->flatten($pages)));
  }

  #[Test]
  public function itemsAddedAtTheSameMomentArePagedWithoutGapsOrDuplicates(): void {
    $expected = [];

    for ($index = 0; $index < 5; $index++) {
      $expected[] = $this->image();
    }

    self::assertSame(5, $this->database()->executeStatement("UPDATE item SET added_at = '2025-06-01 12:00:00'"));

    $pages = $this->pages(self::FEED . '?limit=2', $this->ownerToken);

    self::assertEqualsCanonicalizing($expected, $this->resourceIds($this->flatten($pages)));
    self::assertSame(
      $this->resourceIds($this->listing(self::FEED . '?limit=10', $this->ownerToken)['data']),
      $this->resourceIds($this->flatten($pages)),
    );
  }

  #[Test]
  public function aPageReadsOnlyOnePageOfTheFeed(): void {
    for ($index = 0; $index < 12; $index++) {
      $this->image();
    }

    $this->database();
    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $holder->reset();

    self::assertCount(3, $this->rows(self::FEED . '?limit=3', $this->ownerToken));

    /** @var list<array{sql: string, params: array<int, mixed>, types: array<int, \Doctrine\DBAL\ParameterType>}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];
    $connection = $this->database();
    $read = [];

    foreach ($queries as $query) {
      if (\preg_match('/\b(?:FROM|JOIN)\s+["`]?item["`]?(?![\w])/i', $query['sql']) !== 1) {
        continue;
      }

      if (!\str_starts_with(\ltrim($query['sql']), 'SELECT')) {
        continue;
      }

      $params = $query['params'];
      $types = $query['types'];
      \ksort($params);
      \ksort($types);
      $read[] = \count($connection->fetchAllAssociative($query['sql'], \array_values($params), \array_values($types)));
    }

    self::assertNotSame([], $read);
    self::assertLessThanOrEqual(4, \max([0, ...$read]), 'A query read more of the feed than one page.');
  }

  #[Test]
  #[TestWith([true, 200])]
  #[TestWith([false, 401])]
  public function guestsReadExploreOnlyWhenUnauthenticatedAccessIsAllowed(bool $allowed, int $status): void {
    $this->setAccessSettings(['allowUnauthenticatedAccess' => $allowed]);
    $imageId = $this->image();
    $this->database();

    self::assertSame($status, $this->sendJson('GET', self::FEED));

    if ($status === 200) {
      self::assertSame([$imageId], $this->resourceIds($this->listing(self::FEED)['data']));
    }

    self::assertSame([$imageId], $this->resourceIds($this->listing(self::FEED, $this->nonOwnerToken)['data']));
  }
}
