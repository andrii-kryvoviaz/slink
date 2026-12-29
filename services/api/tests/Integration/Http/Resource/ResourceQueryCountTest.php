<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1219')]
final class ResourceQueryCountTest extends HttpTestCase {
  use DrivesContracts;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';

  private function seed(): void {
    $this->setAccessSettings([]);
    $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $this->createUser('nonowner@local.test', 'nonowneruser', self::PASSWORD);
    $this->ownerToken = $this->login('owneruser', self::PASSWORD);
    $this->nonOwnerToken = $this->login('nonowneruser', self::PASSWORD);
  }

  private function bookmarkNewImages(int $count): void {
    for ($index = 0; $index < $count; $index++) {
      $imageId = $this->uploadImage($this->ownerToken, true);
      self::assertSame(201, $this->sendJson('POST', \sprintf('/api/media/%s/bookmark', $imageId), $this->nonOwnerToken));
    }
  }

  /**
   * @return list<string>
   */
  private function queriesOf(callable $read): array {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $entityManager->clear();
    $holder->reset();

    $read();

    /** @var array<int, array{sql: string}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];

    return \array_column($queries, 'sql');
  }

  /**
   * @param list<string> $queries
   * @return list<string>
   */
  private function imageLookups(array $queries): array {
    return \array_values(\array_filter(
      $queries,
      static fn (string $sql): bool => \preg_match('/^SELECT [^(]+ FROM "media" /', $sql) === 1,
    ));
  }

  /**
   * @param list<string> $queries
   * @return list<string>
   */
  private function visibilityLookups(array $queries): array {
    return \array_values(\array_filter(
      $queries,
      static fn (string $sql): bool => \preg_match('/^SELECT \S+ AS \S+ FROM "resource" \S+ LEFT JOIN "user" .+ WHERE \S+ IN \([^)]+\) AND EXISTS/', $sql) === 1,
    ));
  }

  /**
   * @return list<string>
   */
  private function listQueries(string $path, int $expected): array {
    return $this->queriesOf(function () use ($path, $expected): void {
      self::assertCount($expected, $this->rows($path, $this->ownerToken));
    });
  }

  #[Test]
  public function aNotificationPageRunsTheSameQueriesForAnyNumberOfImages(): void {
    $this->seed();
    $this->bookmarkNewImages(1);
    $single = $this->listQueries('/api/notifications', 1);

    $this->bookmarkNewImages(3);
    $several = $this->listQueries('/api/notifications', 4);

    self::assertCount(\count($single), $several);
    self::assertCount(1, $this->imageLookups($several));
  }

  #[Test]
  public function anImageListRunsTheSameQueriesForAnyNumberOfImages(): void {
    $this->seed();
    $this->uploadImage($this->ownerToken, true);
    $single = $this->listQueries('/api/feeds/explore/items', 1);

    $this->uploadImage($this->ownerToken, true);
    $this->uploadImage($this->ownerToken, true);

    self::assertCount(\count($single), $this->listQueries('/api/feeds/explore/items', 3));
  }

  #[Test]
  public function aListOfImagesAndCollectionsAsksOnceWhatIsPublic(): void {
    $this->seed();
    $this->uploadImage($this->ownerToken, true);
    $this->addToExplore($this->ownerToken, $this->createCollection($this->ownerToken));

    self::assertCount(1, $this->visibilityLookups($this->listQueries('/api/feeds/explore/items', 2)));
  }

  #[Test]
  public function aListLoadsTheTagsOfItsImagesTogether(): void {
    $this->seed();
    $tagId = $this->createTag($this->ownerToken, 'query-count');

    for ($index = 0; $index < 2; $index++) {
      $imageId = $this->uploadImage($this->ownerToken, false);
      self::assertSame(204, $this->sendJson('POST', \sprintf('/api/media/%s/tags/%s', $imageId, $tagId), $this->ownerToken));
    }

    $queries = $this->queriesOf(function () use ($tagId): void {
      foreach ($this->rows('/api/media?includeTags=1', $this->ownerToken) as $row) {
        self::assertIsArray($row['tags']);
        self::assertSame([$tagId], \array_column($row['tags'], 'id'));
      }
    });

    self::assertSame([], \array_filter($queries, static fn (string $sql): bool => \str_contains($sql, 'resource_tag.resource_id = ?')));
  }

  #[Test]
  public function aCollectionResourceIsReadWithoutTheImageTable(): void {
    $this->seed();
    $collectionId = $this->createCollection($this->ownerToken);

    $queries = $this->queriesOf(static function () use ($collectionId): void {
      /** @var ResourceRepositoryInterface $resources */
      $resources = static::getContainer()->get(ResourceRepositoryInterface::class);
      self::assertSame($collectionId, $resources->findById($collectionId)?->getUuid());
    });

    self::assertNotSame([], $queries);
    self::assertSame([], \array_filter($queries, static fn (string $sql): bool => \str_contains($sql, '"media"')));
  }

  #[Test]
  #[Group('sc-1723')]
  #[TestWith(['/api/feeds/%s/items?limit=1'])]
  public function aPublishedCollectionRunsTheSameQueriesForAnyNumberOfForeignImages(string $path): void {
    $this->seed();
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true]);
    $collectionId = $this->createCollection($this->ownerToken);
    $this->addImageToCollection($this->ownerToken, $collectionId, $this->uploadImage($this->ownerToken, false));
    $this->addToExplore($this->ownerToken, $collectionId);
    $read = fn (): array => $this->queriesOf(
      fn () => self::assertCount(1, $this->rows(\sprintf($path, $collectionId))),
    );

    $this->seedCollectionItem($collectionId, $this->uploadImage($this->nonOwnerToken, false));
    $single = $read();

    for ($index = 0; $index < 3; $index++) {
      $this->seedCollectionItem($collectionId, $this->uploadImage($this->nonOwnerToken, false));
    }

    self::assertCount(\count($single), $read());
  }
}
