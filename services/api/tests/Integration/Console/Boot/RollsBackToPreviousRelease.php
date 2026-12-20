<?php

declare(strict_types=1);

namespace Tests\Integration\Console\Boot;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationRunner;

trait RollsBackToPreviousRelease {
  use RunsBootCommand;

  private ?string $previousSchemaBackup = null;

  private function rollBackToPreviousRelease(): void {
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
    $entityManager->clear();

    $database = $this->databasePath();
    $this->previousSchemaBackup = $database . '.before-version-rollback';
    $this->connection()->executeStatement('PRAGMA wal_checkpoint(TRUNCATE)');
    \copy($database, $this->previousSchemaBackup);

    $this->connection()->executeStatement('DROP TABLE IF EXISTS messenger_messages');

    foreach ($this->tablesWithVersionColumn() as $table) {
      $this->connection()->executeStatement(\sprintf('ALTER TABLE "%s" DROP COLUMN version', $table));
    }

    $this->connection()->executeStatement('ALTER TABLE "image" ADD COLUMN bookmark_count INTEGER DEFAULT 0 NOT NULL');

    $this->connection()->executeStatement(
      <<<'SQL'
        DELETE FROM doctrine_migration_versions
        WHERE version IN (?, ?, ?)
        SQL,
      [
        'Slink\\Shared\\Infrastructure\\Persistence\\Doctrine\\Migrations\\Version20261031113024',
        'Slink\\Shared\\Infrastructure\\Persistence\\Doctrine\\Migrations\\Version20261031161157',
        'Slink\\Shared\\Infrastructure\\Persistence\\Doctrine\\Migrations\\Version20261031202314',
      ],
    );
  }

  private function bootApplicationOnPreviousReleaseDatabase(): void {
    $dataMigrations = $this->createStub(DataMigrationRunner::class);
    $dataMigrations->method('getPending')->willReturn([]);
    static::getContainer()->set(DataMigrationRunner::class, $dataMigrations);

    [$status, $output] = $this->bootResult();

    self::assertSame(0, $status, $output);
  }

  private function restorePreviousReleaseBackup(): void {
    if ($this->previousSchemaBackup === null) {
      return;
    }

    $database = $this->databasePath();
    $this->connection()->close();
    foreach (['-wal', '-shm'] as $suffix) {
      @\unlink($database . $suffix);
    }
    \rename($this->previousSchemaBackup, $database);
  }

  private function databasePath(): string {
    $path = $this->connection()->getParams()['path'] ?? null;
    self::assertIsString($path);

    return $path;
  }

  /**
   * @return list<string>
   */
  private function tablesWithVersionColumn(): array {
    /** @var list<string> $tables */
    $tables = $this->connection()->fetchFirstColumn(
      <<<'SQL'
        SELECT t.name
        FROM sqlite_master t, pragma_table_info(t.name) c
        WHERE t.type = 'table' AND c.name = 'version' AND t.name NOT LIKE '%migration%'
        ORDER BY t.name
        SQL,
    );

    return $tables;
  }
}
