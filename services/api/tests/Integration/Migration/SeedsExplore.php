<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\Version;

trait SeedsExplore {
  use MigratesFromBaseline;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string NON_OWNER = '10000000-0000-4000-8000-000000000002';
  private const string PUBLIC_IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string PRIVATE_IMAGE = '20000000-0000-4000-8000-000000000002';
  private const string GUEST_IMAGE = '20000000-0000-4000-8000-000000000003';
  private const string THEIR_IMAGE = '20000000-0000-4000-8000-000000000004';
  private const string COLLECTION = '40000000-0000-4000-8000-000000000001';

  private const array images = [
    self::PUBLIC_IMAGE => ['owner' => self::OWNER, 'createdAt' => '2024-05-06 07:08:09.250000', 'isPublic' => 1],
    self::PRIVATE_IMAGE => ['owner' => self::OWNER, 'createdAt' => '2024-02-03 04:05:06', 'isPublic' => 0],
    self::GUEST_IMAGE => ['owner' => null, 'createdAt' => '2024-05-06 07:08:09.750000', 'isPublic' => 1],
    self::THEIR_IMAGE => ['owner' => self::NON_OWNER, 'createdAt' => '2024-01-02 03:04:05', 'isPublic' => 1],
  ];

  /** @var array<string, array<string, array<string, mixed>>> */
  private array $beforeExplore = [];

  private function seedLegacy(bool $restricted = false): Connection {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $this->seedUser($legacy, self::OWNER, 'owner');
    $this->seedUser($legacy, self::NON_OWNER, 'nonOwner');

    foreach (self::images as $id => $image) {
      $this->seedImage($legacy, $id, $image['owner']);
      $legacy->update('image', ['created_at' => $image['createdAt'], 'is_public' => $image['isPublic']], ['uuid' => $id]);
    }

    $this->seedCollection($legacy, self::COLLECTION, self::OWNER);
    $this->seedItem($legacy, 'c0000000-0000-4000-8000-000000000001', self::COLLECTION, self::PUBLIC_IMAGE);
    $this->seedItem($legacy, 'c0000000-0000-4000-8000-000000000002', self::COLLECTION, self::PRIVATE_IMAGE);

    if ($restricted) {
      $legacy->insert('settings', [
        'key' => 'image.allowOnlyPublicImages',
        'value' => 'true',
        'type' => 'boolean',
        'category' => 'image',
      ]);
    }

    return $legacy;
  }

  private function migrateUntilExplore(): Version {
    $factory = $this->factory();
    $connection = $factory->getConnection();
    $connection->executeStatement(\sprintf('PRAGMA foreign_keys = %d', $this->enforced));

    foreach ($this->versions($factory->getMigrationStatusCalculator()->getNewMigrations()->getItems()) as $version) {
      $this->beforeExplore = new SchemaSnapshot()->capture($connection);
      $this->execute($factory, [$version]);

      if ($this->exploreFeeds($connection) !== []) {
        return $version;
      }
    }

    self::fail('No migration creates the explore feed.');
  }

  private function rollBack(Version $version): Connection {
    self::ensureKernelShutdown();
    static::bootKernel(['environment' => 'test']);
    $factory = $this->factory();
    $connection = $factory->getConnection();
    $connection->executeStatement(\sprintf('PRAGMA foreign_keys = %d', $this->enforced));
    $factory->getMigrator()->migrate(
      $factory->getMigrationPlanCalculator()->getPlanForVersions([$version], Direction::DOWN),
      new MigratorConfiguration(),
    );

    return $connection;
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function exploreFeeds(Connection $connection): array {
    if ($connection->fetchOne("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'feed'") === 0) {
      return [];
    }

    return $connection->fetchAllAssociative("SELECT uuid, root_id FROM feed WHERE type = 'explore'");
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function exploreItems(Connection $connection): array {
    return $connection->fetchAllAssociative(
      <<<'SQL'
        SELECT i.resource_id, i.group_id, i.added_by, i.added_at
        FROM item i JOIN feed f ON f.uuid = i.root_id AND f.uuid = i.feed_id
        WHERE f.type = 'explore'
        ORDER BY i.position
        SQL,
    );
  }
}
