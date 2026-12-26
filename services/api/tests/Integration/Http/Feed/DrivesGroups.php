<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

trait DrivesGroups {
  /** @var array<string, string> */
  private array $images = [];
  private string $collection = '';

  private function fillCollection(): void {
    $this->collection = $this->createCollection($this->ownerToken);

    foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
      $this->database();
      $this->images[$name] = $this->uploadImage($this->ownerToken, false);
    }

    $this->added($this->ownerToken, $this->collection, ...\array_values($this->images));
  }

  private function item(string $name): string {
    return $this->itemOf($this->collection, $this->images[$name]);
  }

  /**
   * @param list<string> $itemIds
   */
  private function createGroup(?string $token, string $feedId, string $name, array $itemIds): int {
    $this->database();

    return $this->sendJson('POST', \sprintf('/api/feeds/%s/groups', $feedId), $token, ['name' => $name, 'itemIds' => $itemIds]);
  }

  private function renameGroup(?string $token, string $groupId, string $name): int {
    $this->database();

    return $this->sendJson('PATCH', \sprintf('/api/feeds/%s', $groupId), $token, ['name' => $name]);
  }

  private function ungroup(?string $token, string $groupId): int {
    $this->database();

    return $this->sendJson('POST', \sprintf('/api/feeds/%s/ungroup', $groupId), $token);
  }

  private function grouped(string $name, string ...$images): string {
    return $this->groupedIn($this->collection, $name, ...\array_map($this->item(...), \array_values($images)));
  }

  private function groupedIn(string $rootId, string $name, string ...$itemIds): string {
    $this->assertSucceeded($this->createGroup($this->ownerToken, $rootId, $name, \array_values($itemIds)));
    $groupId = $this->database()->fetchOne(
      "SELECT uuid FROM feed WHERE type = 'group' AND root_id = ? AND name = ?",
      [$rootId, $name],
    );
    self::assertIsString($groupId, 'The group has no feed under its collection.');

    return $groupId;
  }

  private function groupItem(string $groupId): string {
    $itemId = $this->database()->fetchOne('SELECT uuid FROM item WHERE group_id = ?', [$groupId]);
    self::assertIsString($itemId, 'The group has no item.');

    return $itemId;
  }

  /**
   * @return array{feeds: list<array<string, mixed>>, items: list<array<string, mixed>>}
   */
  private function state(): array {
    return [
      'feeds' => $this->database()->fetchAllAssociative('SELECT * FROM feed ORDER BY uuid'),
      'items' => $this->everyItem(),
    ];
  }

  /**
   * @return list<string>
   */
  private function outline(string $feedId, ?string $token): array {
    $names = \array_flip($this->images);
    $outline = [];

    foreach ($this->listing(\sprintf('/api/feeds/%s/items?limit=50', $feedId), $token)['data'] as $entry) {
      if (\is_array($entry['group'] ?? null)) {
        self::assertIsString($entry['group']['name']);
        $outline[] = $entry['group']['name'];

        continue;
      }

      self::assertIsArray($entry['resource']);
      self::assertIsString($entry['resource']['id']);
      $outline[] = $names[$entry['resource']['id']] ?? $entry['resource']['id'];
    }

    return $outline;
  }
}
