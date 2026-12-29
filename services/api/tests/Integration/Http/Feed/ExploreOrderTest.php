<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Voter\AccessTestCase;

#[Group('sc-1713')]
final class ExploreOrderTest extends AccessTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesListing;

  private const string FEED = '/api/feeds/explore/items';
  private const int ITEMS = 100_000;

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
  }

  #[Test]
  public function imagesAndCollectionsAreListedByTheirLastPublication(): void {
    $clock = self::mockTime();
    $resources = [];

    foreach (['early image', 'image', 'collection', 'late image'] as $name) {
      $this->database();
      $resources[$name] = $name === 'collection'
        ? $this->createCollection($this->ownerToken)
        : $this->uploadImage($this->ownerToken, false);
      $clock->sleep(2);
    }

    foreach (['late image', 'image', 'collection', 'early image'] as $name) {
      $this->added($this->ownerToken, 'explore', $resources[$name]);
      $clock->sleep(2);
    }

    self::assertSame(
      [$resources['early image'], $resources['collection'], $resources['image'], $resources['late image']],
      $this->resourceIds($this->listing(self::FEED)['data']),
    );

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, 'explore', [$resources['image']]));
    $clock->sleep(2);
    $this->added($this->ownerToken, 'explore', $resources['image']);

    $pages = $this->pages(self::FEED . '?limit=1');
    self::assertSame([1, 1, 1, 1], $this->sizes($pages));
    self::assertSame(
      [$resources['image'], $resources['early image'], $resources['collection'], $resources['late image']],
      $this->resourceIds($this->flatten($pages)),
    );
  }

  #[Test]
  public function aLargeFeedIsReadThroughThePublicationIndex(): void {
    $this->seed();
    $next = self::FEED . '?limit=3';
    $listed = [];

    foreach (['first page', 'next page'] as $page) {
      $holder = $this->queries();
      $holder->reset();
      $listing = $this->listing($next);
      $this->assertReadsThroughTheIndex($holder, $page);
      self::assertIsString($listing['meta']['next'] ?? null);
      $next = $listing['meta']['next'];
      $listed = [...$listed, ...$this->resourceIds($listing['data'])];
    }

    self::assertSame(\array_map(self::seeded(...), \range(self::ITEMS, self::ITEMS - 5)), $listed);
  }

  private function queries(): DebugDataHolder {
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    self::assertInstanceOf(DebugDataHolder::class, $holder);

    return $holder;
  }

  private function assertReadsThroughTheIndex(DebugDataHolder $holder, string $page): void {
    /** @var list<array{sql: string, params: array<int, mixed>, types: array<int, \Doctrine\DBAL\ParameterType>}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];
    $ordered = 0;

    foreach ($queries as $query) {
      $tables = self::tables($query['sql']);

      if (!\in_array('item', $tables, true) || !\str_starts_with(\ltrim($query['sql']), 'SELECT')) {
        continue;
      }

      $plan = $this->plan($query);

      foreach ($plan as $step) {
        if (\preg_match('/^SCAN (\w+)/', $step, $scan) === 1) {
          self::assertArrayNotHasKey($scan[1], $tables, \sprintf("%s\n%s", $query['sql'], \implode("\n", $plan)));
        }
      }

      if (\preg_match('/ORDER BY[^)]*added_at/i', $query['sql']) === 1) {
        $ordered++;
        self::assertStringContainsString('idx_item_feed_added_at', \implode("\n", $plan), $query['sql']);
      }
    }

    self::assertGreaterThan(0, $ordered, \sprintf('No query ordered the %s by the time of adding.', $page));
  }

  private function seed(): void {
    $database = $this->database();
    $numbers = \sprintf('WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < %d)', self::ITEMS);
    $id = "printf('%%08x-0000-4000-%s-%%012x', i, i)";
    $resource = \sprintf($id, '8000');
    $item = \sprintf($id, '9000');
    $time = "strftime('%Y-%m-%d %H:%M:%S', '2024-01-01', '+' || i || ' seconds') || '.000000'";

    $database->executeStatement(
      \sprintf("%s INSERT INTO resource (uuid, type, user_id, views, created_at) SELECT %s, 'image', ?, 0, %s FROM n", $numbers, $resource, $time),
      [$this->ownerId],
    );
    $database->executeStatement(
      \sprintf("%s INSERT INTO media (uuid, file_name, description, size, mime_type, kind) SELECT %s, 'seeded.png', '', 1, 'image/png', '{\"type\":\"image\",\"width\":2,\"height\":2}' FROM n", $numbers, $resource),
    );
    self::assertSame(self::ITEMS, (int) $database->executeStatement(
      \sprintf(
        "%s INSERT INTO item (uuid, feed_id, root_id, resource_id, position, added_by, added_at)
          SELECT %s, f.uuid, f.uuid, %s, i, ?, %s FROM n CROSS JOIN feed f WHERE f.type = 'explore'",
        $numbers,
        $item,
        $resource,
        $time,
      ),
      [$this->ownerId],
    ));
  }

  private static function seeded(int $number): string {
    return \sprintf('%08x-0000-4000-8000-%012x', $number, $number);
  }

  /**
   * @return array<string, string>
   */
  private static function tables(string $sql): array {
    \preg_match_all('/\b(?:FROM|JOIN)\s+["`]?(item|resource|image)\b["`]?(?:\s+(?:AS\s+)?(\w+))?/i', $sql, $matches, PREG_SET_ORDER);
    $tables = [];

    foreach ($matches as $match) {
      $tables[$match[1]] = $match[1];

      if (isset($match[2])) {
        $tables[$match[2]] = $match[1];
      }
    }

    return $tables;
  }

  /**
   * @param array{sql: string, params: array<int, mixed>, types: array<int, \Doctrine\DBAL\ParameterType>} $query
   * @return list<string>
   */
  private function plan(array $query): array {
    $params = $query['params'];
    $types = $query['types'];
    \ksort($params);
    \ksort($types);

    /** @var list<string> $plan */
    $plan = \array_column($this->database()->fetchAllAssociative(
      'EXPLAIN QUERY PLAN ' . $query['sql'],
      \array_values($params),
      \array_values($types),
    ), 'detail');

    return $plan;
  }
}
