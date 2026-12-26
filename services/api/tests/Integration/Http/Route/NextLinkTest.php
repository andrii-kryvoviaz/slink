<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Route;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1226')]
final class NextLinkTest extends HttpTestCase {
  use DrivesRoutes;

  private const int PAGE_GUARD = 10;

  private function assertFollowingNextVisitsEveryRowOnce(
    string $path,
    string $query,
    int $total,
    string $actor = 'owner',
    string $key = 'id',
  ): void {
    $filtered = $path . '?' . ($query === '' ? '' : $query . '&') . 'limit=';
    $whole = \array_column($this->data($filtered . '100', $actor), $key);
    self::assertCount($total, $whole, $path);
    self::assertArrayNotHasKey('next', $this->responsePayload()['meta'], $path);

    $this->data($filtered . $total, $actor);
    self::assertArrayNotHasKey('next', $this->responsePayload()['meta'], $path . ' of exactly one full page');

    $next = $filtered . '2';
    $first = (string) \parse_url($next, PHP_URL_QUERY);
    $seen = [];
    $pages = 0;

    while ($next !== null) {
      $payload = $this->answer($next, $actor);
      $rows = $payload['data'];
      self::assertIsArray($rows);
      self::assertLessThanOrEqual(2, \count($rows), $next);
      $seen = [...$seen, ...\array_column($rows, $key)];
      self::assertLessThan(self::PAGE_GUARD, ++$pages, 'meta.next never ends for ' . $path);

      $next = $payload['meta']['next'] ?? null;

      if ($next !== null) {
        self::assertIsString($next);
        self::assertStringStartsWith('/api/', $next);
        $this->assertKeepsParameters($first, $next);
      }
    }

    self::assertSame($whole, $seen, $path);
  }

  private function assertKeepsParameters(string $first, string $next): void {
    \parse_str($first, $expected);
    \parse_str((string) \parse_url($next, PHP_URL_QUERY), $actual);

    foreach ($expected as $name => $value) {
      self::assertEquals($value, $actual[$name] ?? null, \sprintf('%s lost "%s".', $next, $name));
    }
  }

  #[Test]
  public function sharesPageByNext(): void {
    $this->bootActors();
    $collection = $this->collection();

    for ($index = 0; $index < 5; $index++) {
      $this->publishShare($this->ownerToken, $this->createImageShare($this->ownerToken, $this->image()));
    }

    $this->publishShare($this->ownerToken, $this->createCollectionShare($this->ownerToken, $collection));

    $this->assertFollowingNextVisitsEveryRowOnce('/api/shares', 'type=image', 5, key: 'shareId');
  }

  #[Test]
  public function theSharesOfAResourcePageByNext(): void {
    $this->bootActors();
    $image = $this->image();
    $this->publishShare($this->ownerToken, $this->createImageShare($this->ownerToken, $this->image()));

    foreach (['', '?width=1', '?format=jpg'] as $variant) {
      self::assertSame(201, $this->call('POST', \sprintf('/api/media/%s/shares%s', $image, $variant)), $this->content());
      $this->succeed('PUT', \sprintf('/api/share/%s/publish', $this->extractId($this->content())));
    }

    $this->assertFollowingNextVisitsEveryRowOnce(\sprintf('/api/media/%s/shares', $image), 'type=image', 3, key: 'shareId');
  }

  #[Test]
  public function collectionsPageByNext(): void {
    $this->bootActors();

    foreach (['harbour one', 'harbour two', 'forest', 'harbour three', 'harbour four', 'harbour five'] as $name) {
      $this->succeed('POST', '/api/collections', 'owner', ['name' => $name]);
    }

    $this->assertFollowingNextVisitsEveryRowOnce('/api/collections', 'searchTerm=harbour', 5);
  }

  #[Test]
  public function tagsPageByNext(): void {
    $this->bootActors();

    foreach (['boat-a', 'boat-b', 'forest', 'boat-c', 'boat-d', 'boat-e'] as $name) {
      $this->tagged($name);
    }

    $this->assertFollowingNextVisitsEveryRowOnce('/api/tags', 'searchTerm=boat&orderBy=name&order=desc', 5);
  }

  #[Test]
  public function bookmarkersPageByNext(): void {
    $this->bootActors();
    $image = $this->image(true);

    for ($index = 0; $index < 5; $index++) {
      $this->createUser(\sprintf('reader%d@local.test', $index), 'reader' . $index, self::PASSWORD);
      $token = $this->login('reader' . $index, self::PASSWORD);
      $this->database();
      $this->apiRequest('POST', \sprintf('/api/media/%s/bookmark', $image), $token);
    }

    $this->assertFollowingNextVisitsEveryRowOnce(\sprintf('/api/media/%s/bookmarkers', $image), '', 5);
  }

  #[Test]
  public function commentsPageByNext(): void {
    $this->bootActors();
    $image = $this->image(true);
    $clock = self::mockTime();

    for ($index = 0; $index < 5; $index++) {
      $clock->sleep(2);
      $this->database();
      $this->postComment($this->nonOwnerToken, $image, 'words ' . $index);
    }

    $this->assertFollowingNextVisitsEveryRowOnce(\sprintf('/api/media/%s/comments', $image), '', 5);
  }

  #[Test]
  public function notificationsPageByNext(): void {
    $this->bootActors();
    $image = $this->image(true);
    $clock = self::mockTime();
    $this->database();
    $this->apiRequest('POST', \sprintf('/api/media/%s/bookmark', $image), $this->nonOwnerToken);

    for ($index = 0; $index < 5; $index++) {
      $clock->sleep(2);
      $this->database();
      $this->postComment($this->nonOwnerToken, $image, 'words ' . $index);
    }

    $this->assertFollowingNextVisitsEveryRowOnce('/api/notifications', 'type=comment', 5);
  }

  #[Test]
  public function usersPageByNext(): void {
    $this->bootActors();
    $clock = self::mockTime();

    for ($index = 0; $index < 3; $index++) {
      $clock->sleep(2);
      $this->createUser(\sprintf('member%d@local.test', $index), 'member' . $index, self::PASSWORD);
    }

    $this->assertFollowingNextVisitsEveryRowOnce('/api/users/1', 'orderBy=createdAt', 6, 'admin');
  }
}
