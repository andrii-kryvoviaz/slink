<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Listing;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\ClockInterface;
use Tests\Integration\Http\HttpTestCase;

final class OrderTest extends HttpTestCase {
  private const int COUNT = 5;
  private const int LIMIT = 2;
  private const float STEP = 0.001;
  private const array STAMPS = [
    '2026-01-01 10:00:00',
    '2026-01-01 10:00:00',
    '2026-01-01 10:00:00.000001',
    '2026-01-01 10:00:00.500000',
    '2026-01-01 10:00:00.500000',
    '2026-01-01 10:00:01',
  ];
  private const array LIMITS = [1, 2, 4];

  private ClockInterface $clock;
  private string $ownerToken = '';
  private string $readerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('order-owner@local.test', 'orderowner', self::PASSWORD);
    $this->createUser('order-reader@local.test', 'orderreader', self::PASSWORD);
    $this->ownerToken = $this->login('orderowner', self::PASSWORD);
    $this->readerToken = $this->login('orderreader', self::PASSWORD);
    $this->clock = self::mockTime(\sprintf('@%d.100000', \time()));
  }

  #[Test]
  public function imagesFollowInsertionWithinOneSecond(): void {
    $ids = $this->seed(fn(): string => $this->uploadImage($this->ownerToken, true));

    self::assertSame(\array_reverse($ids), $this->walkCursor('/api/images', $this->ownerToken, static fn(array $row): mixed => $row['id']));
  }

  #[Test]
  public function imagesWithEqualAndWholeSecondTimestampsWalkWithoutGapsOrDuplicates(): void {
    $ids = [];
    for ($index = 0; $index < \count(self::STAMPS); $index++) {
      $ids[] = $this->uploadImage($this->ownerToken, true);
    }

    /** @var EntityManagerInterface $manager */
    $manager = static::getContainer()->get(EntityManagerInterface::class);
    $connection = $manager->getConnection();
    foreach ($ids as $index => $id) {
      $connection->executeStatement('UPDATE image SET created_at = ? WHERE uuid = ?', [self::STAMPS[$index], $id]);
    }
    $manager->clear();

    $expected = [$ids[5]];
    foreach ([[$ids[3], $ids[4]], [$ids[2]], [$ids[0], $ids[1]]] as $tied) {
      \rsort($tied);
      $expected = [...$expected, ...$tied];
    }

    foreach (self::LIMITS as $limit) {
      self::assertSame(
        $expected,
        $this->walkCursor('/api/images', $this->ownerToken, static fn(array $row): mixed => $row['id'], $limit),
        \sprintf('limit %d', $limit),
      );
    }
  }

  #[Test]
  public function collectionsFollowInsertionWithinOneSecond(): void {
    $ids = $this->seed(fn(): string => $this->createCollection($this->ownerToken));

    self::assertSame(\array_reverse($ids), $this->walkCursor('/api/collections', $this->ownerToken, static fn(array $row): mixed => $row['id']));
  }

  #[Test]
  public function bookmarksFollowInsertionWithinOneSecond(): void {
    $images = $this->images();

    $ids = $this->seed(function () use (&$images): string {
      $imageId = (string) \array_shift($images);
      $status = $this->apiRequest('POST', \sprintf('/api/image/%s/bookmark', $imageId), $this->readerToken);
      self::assertContains($status, [200, 201, 204], 'Bookmark failed: ' . (string) $this->client->getResponse()->getContent());

      return $imageId;
    });

    self::assertSame(\array_reverse($ids), $this->walkCursor('/api/bookmarks', $this->readerToken, static fn(array $row): mixed => $row['image']['id'] ?? null));
  }

  #[Test]
  public function collectionItemsFollowInsertionWithinOneSecond(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $images = $this->images();

    $ids = $this->seed(function () use (&$images, $collectionId): string {
      $imageId = (string) \array_shift($images);
      $this->addImageToCollection($this->ownerToken, $collectionId, $imageId);

      return $imageId;
    });

    self::assertSame(\array_reverse($ids), $this->walkCursor(\sprintf('/api/collection/%s/items', $collectionId), $this->ownerToken, static fn(array $row): mixed => $row['itemId']));
  }

  #[Test]
  public function sharesFollowInsertionWithinOneSecond(): void {
    $images = $this->images();

    $ids = $this->seed(function () use (&$images): string {
      $shareId = $this->createImageShare($this->ownerToken, (string) \array_shift($images));
      $this->publishShare($this->ownerToken, $shareId);

      return $shareId;
    });

    self::assertSame(\array_reverse($ids), $this->walkCursor('/api/shares', $this->ownerToken, static fn(array $row): mixed => $row['id']));
  }

  #[Test]
  public function commentsFollowInsertionWithinOneSecond(): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $ids = $this->seed(fn(): string => $this->postComment($this->readerToken, $imageId, 'order'));

    self::assertSame(\array_reverse($ids), $this->walkPages(\sprintf('/api/image/%s/comments', $imageId), $this->ownerToken));
  }

  #[Test]
  public function notificationsFollowInsertionWithinOneSecond(): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $comments = $this->seed(fn(): string => $this->postComment($this->readerToken, $imageId, 'order'));

    $status = $this->apiRequest('GET', '/api/notifications?limit=100', $this->ownerToken);
    self::assertSame(200, $status);
    /** @var array{data: list<array{id: string, relatedComment?: array{id?: string}}>} $payload */
    $payload = $this->responsePayload();
    $byComment = [];
    foreach ($payload['data'] as $row) {
      $byComment[(string) ($row['relatedComment']['id'] ?? '')] = $row['id'];
    }
    $ids = \array_map(static fn(string $comment): string => $byComment[$comment] ?? '', $comments);

    self::assertSame(\array_reverse($ids), $this->walkPages('/api/notifications', $this->ownerToken));
  }

  #[Test]
  public function tagsFollowInsertionWithinOneSecond(): void {
    $ids = $this->seed(fn(): string => $this->createTag(\bin2hex(\random_bytes(4))));

    foreach (['createdAt', 'updatedAt'] as $field) {
      self::assertSame(
        \array_reverse($ids),
        $this->walkPages(\sprintf('/api/tags?orderBy=%s&order=desc&includeChildren=true', $field), $this->ownerToken),
        $field,
      );
    }
  }

  /**
   * @param \Closure(): string $create
   * @return list<string>
   */
  private function seed(\Closure $create): array {
    $ids = [];
    for ($index = 0; $index < self::COUNT; $index++) {
      $this->clock->sleep(self::STEP);
      $ids[] = $create();
    }

    return $ids;
  }

  /**
   * @return list<string>
   */
  private function images(): array {
    $images = [];
    for ($index = 0; $index < self::COUNT; $index++) {
      $images[] = $this->uploadImage($this->ownerToken, true);
    }

    return $images;
  }

  private function createTag(string $name): string {
    $status = $this->apiRequest(
      'POST',
      '/api/tags',
      $this->ownerToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['name' => $name], JSON_THROW_ON_ERROR),
    );
    self::assertSame(201, $status, 'Create tag failed: ' . (string) $this->client->getResponse()->getContent());

    return $this->extractId((string) $this->client->getResponse()->getContent());
  }

  /**
   * @param \Closure(array<string, mixed>): mixed $key
   * @return list<mixed>
   */
  private function walkCursor(string $path, string $token, \Closure $key, int $limit = self::LIMIT): array {
    $ids = [];
    $cursor = null;

    do {
      $query = ['limit' => $limit];
      if ($cursor !== null) {
        $query['cursor'] = $cursor;
      }

      $payload = $this->page($path, $token, $query);
      foreach ($payload['data'] as $row) {
        $ids[] = $key($row);
      }
      $cursor = $payload['meta']['nextCursor'] ?? null;
    } while ($cursor !== null);

    return $ids;
  }

  /**
   * @return list<mixed>
   */
  private function walkPages(string $path, string $token): array {
    $ids = [];

    for ($page = 1; $page <= \intdiv(self::COUNT, self::LIMIT) + 1; $page++) {
      $payload = $this->page($path, $token, ['limit' => self::LIMIT, 'page' => $page]);
      foreach ($payload['data'] as $row) {
        $ids[] = $row['id'];
      }
    }

    return $ids;
  }

  /**
   * @param array<string, int|string> $query
   * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
   */
  private function page(string $path, string $token, array $query): array {
    $separator = '?';
    if (\str_contains($path, '?')) {
      $separator = '&';
    }

    $status = $this->apiRequest('GET', $path . $separator . \http_build_query($query), $token);
    self::assertSame(200, $status, 'List failed: ' . (string) $this->client->getResponse()->getContent());

    /** @var array{data: list<array<string, mixed>>, meta: array<string, mixed>} $payload */
    $payload = $this->responsePayload();

    return $payload;
  }
}
