<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1218')]
final class ShareResourceTest extends KernelTestCase {
  use MigratesFromBaseline;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string COLLECTION = '40000000-0000-4000-8000-000000000001';
  private const string VIDEO = '50000000-0000-4000-8000-000000000001';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';
  private const string ORIGINAL_SHARE = 'b0000000-0000-4000-8000-000000000001';
  private const string RESIZED_SHARE = 'b0000000-0000-4000-8000-000000000002';
  private const string CROPPED_SHARE = 'b0000000-0000-4000-8000-000000000003';
  private const string COLLECTION_SHARE = 'b0000000-0000-4000-8000-000000000004';
  private const string ORPHAN_SHARE = 'b0000000-0000-4000-8000-000000000005';
  private const string signature = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

  private const array shares = [
    self::ORIGINAL_SHARE => ['resource' => self::IMAGE, 'type' => 'image', 'target' => '/image/' . self::IMAGE . '.png', 'published' => 1, 'expiresAt' => null, 'password' => null, 'code' => 'original'],
    self::RESIZED_SHARE => ['resource' => self::IMAGE, 'type' => 'image', 'target' => '/image/' . self::IMAGE . '.png?width=300&s=' . self::signature, 'published' => 1, 'expiresAt' => '2031-04-05 06:07:08', 'password' => null, 'code' => 'resized'],
    self::CROPPED_SHARE => ['resource' => self::IMAGE, 'type' => 'image', 'target' => '/image/' . self::IMAGE . '.png?width=300&height=300&crop=1&s=' . self::signature, 'published' => 0, 'expiresAt' => null, 'password' => null, 'code' => null],
    self::COLLECTION_SHARE => ['resource' => self::COLLECTION, 'type' => 'collection', 'target' => '/collection/' . self::COLLECTION, 'published' => 1, 'expiresAt' => null, 'password' => 'legacy-password-hash', 'code' => 'collected'],
    self::ORPHAN_SHARE => ['resource' => self::MISSING, 'type' => 'image', 'target' => '/image/' . self::MISSING . '.png', 'published' => 1, 'expiresAt' => null, 'password' => null, 'code' => 'orphaned'],
  ];

  #[Test]
  public function everyLegacyShareKeepsItsValuesAndPointsAtItsResource(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $this->seedLegacyShares($legacy);
    $shares = $legacy->fetchAllAssociative(
      'SELECT uuid, shareable_id AS resource_id, target_url, created_at, is_published, expires_at, password_hash FROM share WHERE uuid <> ? ORDER BY uuid',
      [self::ORPHAN_SHARE],
    );
    $shortUrls = $legacy->fetchAllAssociative(
      'SELECT uuid, share_id, short_code FROM short_url WHERE share_id <> ? ORDER BY uuid',
      [self::ORPHAN_SHARE],
    );

    $head = $this->migrate();

    self::assertSame(
      $shares,
      $head->fetchAllAssociative('SELECT uuid, resource_id, target_url, created_at, is_published, expires_at, password_hash FROM share ORDER BY uuid'),
    );
    self::assertSame($shortUrls, $head->fetchAllAssociative('SELECT uuid, share_id, short_code FROM short_url ORDER BY uuid'));
    self::assertSame([], $head->fetchAllAssociative('PRAGMA foreign_key_check'));
  }

  #[Test]
  public function theShareTableReferencesItsResourceByForeignKeyOnly(): void {
    $this->start(Baseline::empty());

    $schema = new SchemaSnapshot()->capture($this->migrate());
    $share = $schema['share'];

    self::assertSame([], \array_values(\array_intersect(['shareable_id', 'shareable_type'], \array_keys($share['columns']))));
    self::assertArrayHasKey('resource_id', $share['columns']);
    self::assertTrue($share['columns']['resource_id']['notNull'] ?? null);

    $key = $share['foreignKeys']['resource_id -> resource'] ?? null;
    self::assertIsArray($key);
    self::assertSame(['uuid'], $key['to']);
    self::assertSame('CASCADE', $key['onDelete']);

    $unique = $this->uniquenessByLeadingColumn($share['indexes']);
    self::assertSame(false, $unique['resource_id'] ?? null);
    self::assertSame(false, $unique['target_url'] ?? null);
    self::assertSame(false, $unique['is_published'] ?? null);
    self::assertSame(false, $unique['expires_at'] ?? null);

    self::assertSame('CASCADE', $schema['short_url']['foreignKeys']['share_id -> share']['onDelete'] ?? null);
    $shortUrl = $this->uniquenessByLeadingColumn($schema['short_url']['indexes']);
    self::assertSame(true, $shortUrl['share_id'] ?? null);
    self::assertSame(true, $shortUrl['short_code'] ?? null);
  }

  #[Test]
  public function aShareForAMissingResourceIsRefused(): void {
    $this->start(Baseline::empty());
    $head = $this->migrate();
    $head->executeStatement('PRAGMA foreign_keys = ON');

    $this->expectException(ForeignKeyConstraintViolationException::class);

    $this->insertShare($head, self::ORIGINAL_SHARE, self::MISSING);
  }

  #[Test]
  public function deletingAResourceOfAnyTypeRemovesItsSharesAndShortUrls(): void {
    $this->start(Baseline::empty());
    $head = $this->migrate();
    $head->executeStatement('PRAGMA foreign_keys = ON');
    $head->insert('resource', ['uuid' => self::VIDEO, 'type' => 'video', 'views' => 0, 'created_at' => self::seededAt]);
    $this->insertShare($head, self::ORIGINAL_SHARE, self::VIDEO);
    $this->insertShare($head, self::RESIZED_SHARE, self::VIDEO);
    $head->insert('short_url', ['uuid' => self::ORIGINAL_SHARE, 'share_id' => self::ORIGINAL_SHARE, 'short_code' => 'original']);

    $head->delete('resource', ['uuid' => self::VIDEO]);

    self::assertSame([], $head->fetchFirstColumn('SELECT uuid FROM share'));
    self::assertSame([], $head->fetchFirstColumn('SELECT uuid FROM short_url'));
  }

  private function insertShare(Connection $connection, string $id, string $resourceId): void {
    $connection->insert('share', [
      'uuid' => $id,
      'resource_id' => $resourceId,
      'target_url' => '/video/' . $id,
      'created_at' => self::seededAt,
    ]);
  }

  private function seedLegacyShares(Connection $connection): void {
    $this->seedUser($connection, self::OWNER, 'owner');
    $this->seedImage($connection, self::IMAGE, self::OWNER);
    $this->seedCollection($connection, self::COLLECTION, self::OWNER);

    foreach (self::shares as $id => $share) {
      $connection->insert('share', [
        'uuid' => $id,
        'target_url' => $share['target'],
        'created_at' => self::seededAt,
        'shareable_id' => $share['resource'],
        'shareable_type' => $share['type'],
        'is_published' => $share['published'],
        'expires_at' => $share['expiresAt'],
        'password_hash' => $share['password'],
      ]);

      if ($share['code'] !== null) {
        $connection->insert('short_url', ['uuid' => $id, 'share_id' => $id, 'short_code' => $share['code']]);
      }
    }
  }

  /**
   * @param array<string, array<string, mixed>> $indexes
   * @return array<string, bool>
   */
  private function uniquenessByLeadingColumn(array $indexes): array {
    $uniqueness = [];

    foreach ($indexes as $index) {
      /** @var list<array{name: string}> $columns */
      $columns = $index['columns'];
      $uniqueness[$columns[0]['name']] = (bool) $index['unique'];
    }

    return $uniqueness;
  }
}
