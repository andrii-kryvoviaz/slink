<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

trait DrivesListing {
  private const int PAGE_GUARD = 20;

  /**
   * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
   */
  private function listing(string $path, ?string $token = null): array {
    $this->database();
    /** @var array{data: list<array<string, mixed>>, meta: array<string, mixed>} $payload */
    $payload = $this->read($path, $token);

    return $payload;
  }

  /**
   * @return list<array{data: list<array<string, mixed>>, meta: array<string, mixed>}>
   */
  private function pages(string $path, ?string $token = null): array {
    $pages = [];
    $next = $path;

    while ($next !== null) {
      $page = $this->listing($next, $token);
      $pages[] = $page;
      self::assertLessThan(self::PAGE_GUARD, \count($pages), 'meta.next never ends.');
      $next = null;

      if (\array_key_exists('next', $page['meta'])) {
        self::assertIsString($page['meta']['next']);
        self::assertKeepsParameters($path, $page['meta']['next']);
        self::assertArrayHasKey('nextCursor', $page['meta']);
        $next = $page['meta']['next'];
      }
    }

    return $pages;
  }

  private static function assertKeepsParameters(string $first, string $next): void {
    self::assertSame(\parse_url($first, PHP_URL_PATH), \parse_url($next, PHP_URL_PATH));
    \parse_str((string) \parse_url($first, PHP_URL_QUERY), $expected);
    \parse_str((string) \parse_url($next, PHP_URL_QUERY), $actual);
    self::assertArrayHasKey('cursor', $actual);

    foreach ($expected as $name => $value) {
      self::assertEquals($value, $actual[$name] ?? null, \sprintf('meta.next lost "%s".', $name));
    }
  }

  /**
   * @param list<array{data: list<array<string, mixed>>, meta: array<string, mixed>}> $pages
   * @return list<array<string, mixed>>
   */
  private function flatten(array $pages): array {
    return \array_merge(...\array_column($pages, 'data'));
  }

  /**
   * @param list<array{data: list<array<string, mixed>>, meta: array<string, mixed>}> $pages
   * @return list<int>
   */
  private function sizes(array $pages): array {
    return \array_map(static fn (array $page): int => \count($page['data']), $pages);
  }

  /**
   * @param list<array<string, mixed>> $items
   * @return list<mixed>
   */
  private function resourceIds(array $items): array {
    return \array_column(\array_column($items, 'resource'), 'id');
  }

  /**
   * @param array<string, mixed> $resource
   */
  private function assertImageResource(
    array $resource,
    string $imageId,
    string $ownerId,
    bool $isPublic,
    ?string $url = null,
  ): void {
    self::assertSame('image', $resource['type']);
    self::assertSame($imageId, $resource['id']);
    self::assertIsArray($resource['owner']);
    self::assertSame($ownerId, $resource['owner']['id']);
    self::assertSame($isPublic, $resource['isPublic']);
    self::assertArrayHasKey('views', $resource);
    self::assertArrayHasKey('createdAt', $resource);
    self::assertArrayHasKey('bookmarkCount', $resource);
    self::assertArrayNotHasKey('collection', $resource);
    self::assertIsArray($resource['media']);
    self::assertSame($url ?? \sprintf('/api/image/public/%s.png', $imageId), $resource['media']['url']);
    self::assertSame(
      $this->database()->fetchOne('SELECT file_name FROM image WHERE uuid = ?', [$imageId]),
      $resource['media']['fileName'],
    );
    self::assertSame('image/png', $resource['media']['mimeType']);
    self::assertSame(2, $resource['media']['width']);
    self::assertSame(2, $resource['media']['height']);
    self::assertGreaterThan(0, $resource['media']['size']);
  }

  private function setViews(string $resourceId, int $views): void {
    self::assertSame(1, $this->database()->executeStatement(
      'UPDATE resource SET views = ? WHERE uuid = ?',
      [$views, $resourceId],
    ));
    $this->database();
  }

  private function describe(string $token, string $imageId, string $description): void {
    $this->database();
    $this->assertSucceeded($this->sendJson('PATCH', '/api/image/' . $imageId, $token, ['description' => $description]));
  }

  private function tag(string $token, string $imageId, string $tagId): void {
    $this->database();
    $this->assertSucceeded($this->sendJson('POST', \sprintf('/api/images/%s/tags/%s', $imageId, $tagId), $token));
  }
}
