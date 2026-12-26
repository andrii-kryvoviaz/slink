<?php

declare(strict_types=1);

namespace Tests\Integration\Console\Boot;

use Doctrine\DBAL\Connection;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationRunner;
use Tests\Integration\Migration\Baseline;
use Tests\Integration\Migration\MigratesFromBaseline;

trait RollsBackToPreviousRelease {
  use MigratesFromBaseline;
  use RunsBootCommand;

  /** @var array<string, int> */
  private array $sessions = [];

  private function rollBackToPreviousRelease(string $release = 'v1.14.8'): void {
    /** @var array<string, int> $sessions */
    $sessions = $this->connection()->fetchAllKeyValue('SELECT uuid, token_version FROM "user"');
    $this->sessions = $sessions;
    $current = $this->path($this->connection());
    $this->copy($current, $this->start(Baseline::release($release)));
    $this->useEnv([]);
  }

  private function bootApplicationOnPreviousReleaseDatabase(): void {
    $dataMigrations = $this->createStub(DataMigrationRunner::class);
    $dataMigrations->method('getPending')->willReturn([]);
    static::getContainer()->set(DataMigrationRunner::class, $dataMigrations);

    [$status, $output] = $this->bootResult();

    self::assertSame(0, $status, $output);
    $this->keepSessions();
  }

  private function keepSessions(): void {
    foreach ($this->sessions as $id => $version) {
      $this->connection()->update('"user"', ['token_version' => $version], ['uuid' => $id]);
    }
  }

  private function copy(string $source, Connection $target): void {
    $target->executeStatement('ATTACH DATABASE ? AS source', [$source]);

    /** @var array<string, string> $columns */
    $columns = $target->fetchAllKeyValue(
      <<<'SQL'
        SELECT t.name, group_concat('"' || c.name || '"', ', ')
        FROM main.sqlite_master t, pragma_table_info(t.name, 'main') c
        WHERE t.type = 'table' AND t.name NOT LIKE 'sqlite_%' AND t.name <> 'doctrine_migration_versions'
          AND c.name IN (SELECT name FROM pragma_table_info(t.name, 'source'))
        GROUP BY t.name
        SQL,
    );

    foreach ($columns as $table => $names) {
      $target->executeStatement(\sprintf('DELETE FROM main."%s"', $table));
      $target->executeStatement(\sprintf('INSERT INTO main."%1$s" (%2$s) SELECT %2$s FROM source."%1$s"', $table, $names));
    }

    $target->executeStatement('DETACH DATABASE source');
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
