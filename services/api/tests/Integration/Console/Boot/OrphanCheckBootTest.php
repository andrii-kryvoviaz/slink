<?php

declare(strict_types=1);

namespace Tests\Integration\Console\Boot;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261128000000;
use Tests\Integration\Http\HttpTestCase;
use Tests\Integration\Migration\Baseline;
use Tests\Integration\Migration\MigratesFromBaseline;
use Tests\Integration\Migration\SeedsRows;

#[Group('sc-2140')]
final class OrphanCheckBootTest extends HttpTestCase {
  use MigratesFromBaseline;
  use RunsBootCommand;
  use SeedsRows;

  private const string SHORT_URL = 'a0000000-0000-4000-8000-000000000002';
  private const string COMMENT = '60000000-0000-4000-8000-000000000004';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  private string $copies = '';

  protected function tearDown(): void {
    parent::tearDown();

    if ($this->copies !== '') {
      foreach (\glob($this->copies . '*') ?: [] as $file) {
        @\unlink($file);
      }
    }
  }

  #[Test]
  public function aTableRebuildThatLeavesAnOrphanStopsTheBootAndChangesNothing(): void {
    $this->seedOrphanTheCleanupCannotRemove();
    $before = $this->contents($this->reconnect());

    [$status, $output] = $this->bootResult();

    self::assertNotSame(0, $status, $output);
    $connection = $this->reconnect();
    self::assertSame($before, $this->contents($connection));

    $connection->executeStatement('DROP TRIGGER keep_orphan');
    $this->reconnect();

    [$status, $output] = $this->bootResult();

    self::assertSame(0, $status, $output);
    $connection = $this->reconnect();
    self::assertNotSame($before['versions'], $this->contents($connection)['versions']);
    self::assertSame([], $connection->fetchAllAssociative('PRAGMA foreign_key_check'));
  }

  #[Test]
  public function foreignKeysAreEnforcedAgainAfterATableRebuildIsRefused(): void {
    $this->seedOrphanTheCleanupCannotRemove();
    $connection = $this->reconnect();

    $status = $this->migrationStatus();

    self::assertNotSame(0, $status);
    self::assertEquals(1, $connection->fetchOne('PRAGMA foreign_keys'));
  }

  private function migrationStatus(): int {
    try {
      [$status] = $this->consoleResult(['command' => 'doctrine:migrations:migrate', '--em' => 'read_model']);
    } catch (\Throwable) {
      return 1;
    }

    return $status;
  }

  private function seedOrphanTheCleanupCannotRemove(): void {
    $legacy = $this->start(Baseline::version(Version20261128000000::class));
    $this->copies = \substr($this->path($legacy), 0, -\strlen('.db'));
    $legacy->insert('short_url', ['uuid' => self::SHORT_URL, 'share_id' => self::MISSING, 'short_code' => 'orphan']);
    $this->seedComment($legacy, self::COMMENT, self::MISSING, self::MISSING);
    $legacy->executeStatement(
      'CREATE TRIGGER keep_orphan BEFORE DELETE ON short_url BEGIN SELECT RAISE(IGNORE); END',
    );
  }

  private function reconnect(): Connection {
    self::ensureKernelShutdown();
    static::bootKernel(['environment' => 'test']);

    return $this->connection();
  }

  /**
   * @return array{schema: list<mixed>, comments: list<mixed>, shortUrls: list<mixed>, versions: list<mixed>}
   */
  private function contents(Connection $connection): array {
    return [
      'schema' => $connection->fetchFirstColumn(
        "SELECT sql FROM sqlite_master WHERE tbl_name IN ('comment', 'image_to_tag') ORDER BY type, name",
      ),
      'comments' => $connection->fetchFirstColumn('SELECT uuid FROM comment ORDER BY uuid'),
      'shortUrls' => $connection->fetchFirstColumn('SELECT uuid FROM short_url ORDER BY uuid'),
      'versions' => $connection->fetchFirstColumn('SELECT version FROM doctrine_migration_versions ORDER BY version'),
    ];
  }
}
