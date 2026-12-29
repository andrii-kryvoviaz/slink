<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1221')]
final class FeedQueryTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;

  private string $token = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('feed-query-owner@local.test', 'feedqueryowner', self::PASSWORD);
    $this->token = $this->login('feedqueryowner', self::PASSWORD);
  }

  /**
   * @return array{string, list<string>}
   */
  private function collectionOf(int $size): array {
    $collection = $this->createCollection($this->token);
    $images = [];

    for ($index = 0; $index < $size; $index++) {
      $images[] = $this->uploadImage($this->token, false);
    }

    $this->added($this->token, $collection, ...$images);

    return [$collection, $images];
  }

  /**
   * @param array<mixed>|null $body
   * @return list<string>
   */
  private function selectsOf(int $status, string $method, string $path, ?array $body = null): array {
    $this->database();
    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $holder->reset();

    self::assertSame($status, $this->sendJson($method, $path, $this->token, $body));

    /** @var array<int, array{sql: string}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];

    return \array_values(\array_filter(
      \array_column($queries, 'sql'),
      static fn (string $sql): bool => \str_starts_with($sql, 'SELECT'),
    ));
  }

  #[Test]
  public function aCollectionPageTakesAsManyQueriesForFiveItemsAsForTwo(): void {
    [$small] = $this->collectionOf(2);
    [$large] = $this->collectionOf(5);

    self::assertCount(
      \count($this->selectsOf(200, 'GET', \sprintf('/api/feeds/%s/items', $small))),
      $this->selectsOf(200, 'GET', \sprintf('/api/feeds/%s/items', $large)),
    );
  }

  #[Test]
  public function theFirstImagesAreFoundThroughTheItemsOfTheNamedCollections(): void {
    $this->createUser('feed-query-other@local.test', 'feedqueryother', self::PASSWORD);
    $foreign = $this->uploadImage($this->login('feedqueryother', self::PASSWORD), true);
    $expected = [];

    for ($index = 0; $index < 12; $index++) {
      [$collection, $images] = $this->collectionOf(2);
      $this->seedCollectionItem($collection, $foreign);
      $expected[$collection] = [$images[0]];
    }

    $this->collectionOf(1);
    $this->database();
    /** @var ContentRepositoryInterface $items */
    $items = static::getContainer()->get(ContentRepositoryInterface::class);
    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $holder->reset();

    self::assertEquals($expected, $items->getFirstImageIdsByCollectionIds(\array_keys($expected), 1));

    /** @var list<array{sql: string, params: array<int, mixed>}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];
    self::assertCount(1, $queries);
    $steps = \array_column($this->database()->fetchAllAssociative(
      'EXPLAIN QUERY PLAN ' . $queries[0]['sql'],
      \array_values($queries[0]['params']),
    ), 'detail');
    $reads = \array_values(\preg_grep('/^(SEARCH|SCAN) [ir]/', $steps) ?: []);

    self::assertCount(2, $reads);
    self::assertMatchesRegularExpression('/^SEARCH i\w* USING .*\(root_id=/', $reads[0]);
    self::assertMatchesRegularExpression('/^SEARCH r\w* USING .*\(uuid=/', $reads[1]);
  }

  #[Test]
  public function aReorderTakesAsManyReadsForFiveItemsAsForTwo(): void {
    [$small, $few] = $this->collectionOf(2);
    [$large, $many] = $this->collectionOf(5);
    $reorder = fn (string $collection, array $images): array => $this->selectsOf(
      204,
      'PATCH',
      \sprintf('/api/feeds/%s/items/%s', $collection, $this->itemOf($collection, $images[0])),
      ['before' => $this->itemOf($collection, $images[1])],
    );

    $before = $this->listed($large);
    self::assertCount(\count($reorder($small, $few)), $reorder($large, $many));
    $expected = $before;
    $expected[\array_search($many[0], $before, true)] = $many[1];
    $expected[\array_search($many[1], $before, true)] = $many[0];
    self::assertSame($expected, $this->listed($large));
  }

  #[Test]
  public function anAddTakesAsManyReadsForFiveItemsAsForTwo(): void {
    [, $few] = $this->collectionOf(2);
    [, $many] = $this->collectionOf(5);
    $add = fn (string $collection, array $images): array => $this->selectsOf(
      201,
      'POST',
      \sprintf('/api/feeds/%s/items', $collection),
      ['resourceIds' => $images],
    );
    $small = $this->createCollection($this->token);
    $large = $this->createCollection($this->token);

    self::assertCount(\count($add($small, $few)), $add($large, $many));
    self::assertSame(\array_reverse($many), $this->listed($large));
  }

  #[Test]
  public function aRemovalTakesAsManyReadsForFiveItemsAsForTwo(): void {
    [$small, $few] = $this->collectionOf(2);
    [$large, $many] = $this->collectionOf(5);
    $remove = fn (string $collection, array $images): array => $this->selectsOf(
      200,
      'DELETE',
      \sprintf('/api/feeds/%s/items', $collection),
      ['resourceIds' => $images],
    );

    self::assertCount(\count($remove($small, $few)), $remove($large, $many));
    self::assertSame([], $this->listed($large));
  }

  #[Test]
  public function aMoveThatFitsLoadsTheItemTheAnchorAndOneNeighbour(): void {
    [$collection, $images] = $this->collectionOf(6);
    $moved = $this->itemOf($collection, $images[0]);
    $anchor = $this->itemOf($collection, $images[3]);
    $neighbour = $this->itemOf($collection, $images[4]);
    $this->database();

    $this->assertSucceeded($this->sendJson(
      'PATCH',
      \sprintf('/api/feeds/%s/items/%s', $collection, $moved),
      $this->token,
      ['before' => $anchor],
    ));

    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertEqualsCanonicalizing(
      [$moved, $anchor, $neighbour],
      \array_keys($entityManager->getUnitOfWork()->getIdentityMap()[Item::class] ?? []),
    );
    self::assertSame(
      [$images[5], $images[4], $images[0], $images[3], $images[2], $images[1]],
      $this->listed($collection),
    );
  }

  #[Test]
  public function everyListedImageNamesTheCollectionTheyShare(): void {
    [$shared, $images] = $this->collectionOf(2);
    $second = $this->createCollection($this->token);
    $this->added($this->token, $second, $images[0]);
    $this->database();

    $collections = [];

    foreach ($this->rows('/api/media?limit=10', $this->token) as $row) {
      self::assertIsString($row['id']);
      self::assertIsArray($row['collections']);
      $collections[$row['id']] = \array_column($row['collections'], 'id');
    }

    self::assertEqualsCanonicalizing([$shared, $second], $collections[$images[0]]);
    self::assertSame([$shared], $collections[$images[1]]);
  }
}
