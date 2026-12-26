<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1220')]
final class ResourceTagTest extends KernelTestCase {
  use MigratesFromBaseline;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string GUEST_IMAGE = '20000000-0000-4000-8000-000000000002';
  private const string UNTAGGED_IMAGE = '20000000-0000-4000-8000-000000000003';
  private const string ROOT_TAG = '30000000-0000-4000-8000-000000000001';
  private const string CHILD_TAG = '30000000-0000-4000-8000-000000000002';
  private const string LEAF_TAG = '30000000-0000-4000-8000-000000000003';
  private const string OTHER_TAG = '30000000-0000-4000-8000-000000000004';

  private const array links = [
    ['resource_id' => self::IMAGE, 'tag_id' => self::ROOT_TAG],
    ['resource_id' => self::IMAGE, 'tag_id' => self::LEAF_TAG],
    ['resource_id' => self::GUEST_IMAGE, 'tag_id' => self::CHILD_TAG],
    ['resource_id' => self::GUEST_IMAGE, 'tag_id' => self::OTHER_TAG],
  ];

  #[Test]
  public function everyLegacyImageTagLinkBecomesAResourceTagRowAndTheOldTableIsGone(): void {
    $this->seedLegacyRows($this->start(Baseline::release('v1.14.8')));

    $head = $this->migrate();

    self::assertSame(self::links, $this->linksOf($head));
    self::assertSame([], $head->fetchFirstColumn("SELECT name FROM sqlite_master WHERE tbl_name = 'image_to_tag'"));
    self::assertSame([], $head->fetchAllAssociative('PRAGMA foreign_key_check'));
  }

  #[Test]
  public function theResourceTagTableIsKeyedByBothColumnsIndexedOnEachAndCascadesFromBothSides(): void {
    $this->start(Baseline::empty());

    $schema = new SchemaSnapshot()->capture($this->migrate());

    self::assertArrayHasKey('resource_tag', $schema);
    $table = $schema['resource_tag'];
    self::assertSame(['resource_id', 'tag_id'], \array_keys($table['columns']));
    self::assertSame(1, $table['columns']['resource_id']['primaryKey'] ?? null);
    self::assertSame(2, $table['columns']['tag_id']['primaryKey'] ?? null);

    $indexed = [];

    foreach ($table['indexes'] as $index) {
      /** @var list<array{name: string}> $columns */
      $columns = $index['columns'];
      $indexed[] = \array_column($columns, 'name');
    }

    self::assertContains(['resource_id'], $indexed);
    self::assertContains(['tag_id'], $indexed);

    foreach (['resource_id -> resource', 'tag_id -> tag'] as $name) {
      $key = $table['foreignKeys'][$name] ?? null;
      self::assertIsArray($key, $name);
      self::assertSame(['uuid'], $key['to'], $name);
      self::assertSame('CASCADE', $key['onDelete'], $name);
    }
  }

  #[Test]
  public function deletingAResourceOrATagRemovesOnlyItsMigratedLinks(): void {
    $this->seedLegacyRows($this->start(Baseline::release('v1.14.8')));
    $head = $this->migrate();
    $head->executeStatement('PRAGMA foreign_keys = ON');

    $head->delete('resource', ['uuid' => self::IMAGE]);
    $head->delete('tag', ['uuid' => self::OTHER_TAG]);

    self::assertSame([['resource_id' => self::GUEST_IMAGE, 'tag_id' => self::CHILD_TAG]], $this->linksOf($head));
  }

  private function seedLegacyRows(Connection $connection): void {
    $this->seedUser($connection, self::OWNER, 'owner');
    $this->seedImage($connection, self::IMAGE, self::OWNER);
    $this->seedImage($connection, self::GUEST_IMAGE, null);
    $this->seedImage($connection, self::UNTAGGED_IMAGE, self::OWNER);
    $this->seedTag($connection, self::ROOT_TAG, self::OWNER);
    $this->seedTag($connection, self::CHILD_TAG, self::OWNER, self::ROOT_TAG);
    $this->seedTag($connection, self::LEAF_TAG, self::OWNER, self::CHILD_TAG);
    $this->seedTag($connection, self::OTHER_TAG, self::OWNER);

    foreach (self::links as $link) {
      $connection->insert('image_to_tag', ['image_id' => $link['resource_id'], 'tag_id' => $link['tag_id']]);
    }
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function linksOf(Connection $connection): array {
    return $connection->fetchAllAssociative('SELECT resource_id, tag_id FROM resource_tag ORDER BY resource_id, tag_id');
  }
}
