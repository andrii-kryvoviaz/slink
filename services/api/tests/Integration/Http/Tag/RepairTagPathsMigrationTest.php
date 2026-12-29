<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Tag;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261223163639;
use Tests\Integration\Http\HttpTestCase;

final class RepairTagPathsMigrationTest extends HttpTestCase {
  #[Test]
  public function rebuildsDamagedPathsOfEveryUserAndLeavesCorrectOnesAlone(): void {
    $this->createUser('owner@local.test', 'pathowner', self::PASSWORD);
    $this->createUser('non-owner@local.test', 'pathnonowner', self::PASSWORD);
    $ownerToken = $this->login('pathowner', self::PASSWORD);
    $nonOwnerToken = $this->login('pathnonowner', self::PASSWORD);

    $bucket = $this->createTag($ownerToken, 'bucket');
    $trips = $this->createTag($ownerToken, 'Подорожі', $bucket);
    $mountains = $this->createTag($ownerToken, 'Карпати', $trips);
    $year = $this->createTag($ownerToken, '2026', $mountains);
    $otherBucket = $this->createTag($nonOwnerToken, 'bucket');
    $otherChild = $this->createTag($nonOwnerToken, 'child', $otherBucket);
    $otherLeaf = $this->createTag($nonOwnerToken, 'leaf', $otherChild);

    $orphan = $this->createTag($ownerToken, 'orphan');
    $loop = $this->createTag($ownerToken, 'loop');
    $first = $this->createTag($ownerToken, 'first');
    $second = $this->createTag($ownerToken, 'second', $first);
    $this->connection()->executeStatement('PRAGMA foreign_keys = OFF');
    $this->reparent($orphan, '00000000-0000-4000-8000-000000000000');
    $this->reparent($loop, $loop);
    $this->reparent($first, $second);

    $correct = $this->paths();
    self::assertSame('#bucket/Подорожі/Карпати/2026', $correct[$year]);
    self::assertSame('#bucket/child/leaf', $correct[$otherLeaf]);

    $this->damage($mountains, '#bucket/Подорожі');
    $this->damage($year, '#bucket/Подорожі/2026');
    $this->damage($otherChild, '#shelf/a_b/child');
    $this->watchWrites();

    $this->migrate();

    self::assertSame($correct, $this->paths());
    self::assertEqualsCanonicalizing([$mountains, $year, $otherChild], $this->written());

    $this->migrate();

    self::assertCount(3, $this->written());
  }

  private function connection(): Connection {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager->getConnection();
  }

  /**
   * @return array<int|string, mixed>
   */
  private function paths(): array {
    return $this->connection()->fetchAllKeyValue('SELECT uuid, path FROM "tag" ORDER BY uuid');
  }

  private function damage(string $tagId, string $path): void {
    $this->connection()->update('"tag"', ['path' => $path], ['uuid' => $tagId]);
  }

  private function reparent(string $tagId, string $parentId): void {
    $this->connection()->update('"tag"', ['parent_id' => $parentId, 'path' => '#stray'], ['uuid' => $tagId]);
  }

  private function watchWrites(): void {
    $this->connection()->executeStatement('CREATE TEMP TABLE written (uuid TEXT)');
    $this->connection()->executeStatement(
      'CREATE TEMP TRIGGER watch AFTER UPDATE ON "tag" BEGIN INSERT INTO written VALUES (NEW.uuid); END',
    );
  }

  /**
   * @return list<mixed>
   */
  private function written(): array {
    return $this->connection()->fetchFirstColumn('SELECT uuid FROM written');
  }

  private function migrate(): void {
    $migration = new Version20261223163639($this->connection(), new NullLogger());
    $migration->up(new Schema());

    foreach ($migration->getSql() as $query) {
      $this->connection()->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
    }
  }
}
