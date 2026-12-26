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

  private const array referencesByLegacyColumn = [
    'bookmark' => 'image_id',
    'comment' => 'image_id',
    'notification' => 'reference_id',
  ];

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
      $shared = $this->shared($target, $table);
      $own = \implode(', ', \array_map(static fn (string $column): string => 't.' . $column, \explode(', ', $names)));
      $target->executeStatement(\sprintf('DELETE FROM main."%s"', $table));

      if (\array_key_exists($table, self::referencesByLegacyColumn)) {
        $target->executeStatement(\sprintf(
          'INSERT INTO main."%1$s" (%2$s, %3$s) SELECT %4$s, t.resource_id FROM source."%1$s" t',
          $table,
          $names,
          self::referencesByLegacyColumn[$table],
          $own,
        ));

        continue;
      }

      if ($table === 'share' && !$this->keeps('share', 'shareable_id', $target)) {
        $target->executeStatement(\sprintf(
          'INSERT INTO main."share" (%1$s, shareable_id, shareable_type) SELECT %2$s, t.resource_id, r.type FROM source."share" t JOIN source.resource r ON r.uuid = t.resource_id',
          $names,
          $own,
        ));

        continue;
      }

      if ($shared === []) {
        $target->executeStatement(\sprintf('INSERT INTO main."%1$s" (%2$s) SELECT %2$s FROM source."%1$s"', $table, $names));

        continue;
      }

      $inserted = \implode(', ', \array_map(static fn (string $column): string => \sprintf('"%s"', $column), $shared));
      $selected = \implode(', ', \array_map(static fn (string $column): string => \sprintf('r."%s"', $column), $shared));

      if ($table === 'image' && !$this->keeps('image', 'is_public', $target)) {
        $inserted .= ', is_public';
        $selected .= ", EXISTS (SELECT 1 FROM source.item i JOIN source.feed f ON f.uuid = i.root_id WHERE f.type = 'explore' AND i.resource_id = t.uuid)";
      }

      $target->executeStatement(\sprintf(
        'INSERT INTO main."%1$s" (%2$s, %3$s) SELECT %4$s, %5$s FROM source."%1$s" t JOIN source.resource r ON r.uuid = t.uuid',
        $table,
        $names,
        $inserted,
        $own,
        $selected,
      ));
    }

    if ($this->keeps('media', 'uuid', $target)) {
      $this->splitMedia($target);
    }

    $target->executeStatement('INSERT INTO main.image_to_tag (image_id, tag_id) SELECT resource_id, tag_id FROM source.resource_tag');
    $target->executeStatement('DETACH DATABASE source');
  }

  private function splitMedia(Connection $target): void {
    /** @var list<string> $columns */
    $columns = $target->fetchFirstColumn(
      "SELECT name FROM pragma_table_info('image', 'main') WHERE name IN (SELECT name FROM pragma_table_info('media', 'source'))",
    );
    $target->executeStatement(\sprintf(
      <<<'SQL'
        INSERT INTO main.image (%s, width, height, user_id, views, created_at, is_public)
        SELECT %s, json_extract(t.kind, '$.width'), json_extract(t.kind, '$.height'), r.user_id, r.views, r.created_at,
          EXISTS (SELECT 1 FROM source.item i JOIN source.feed f ON f.uuid = i.root_id WHERE f.type = 'explore' AND i.resource_id = t.uuid)
        FROM source.media t JOIN source.resource r ON r.uuid = t.uuid
        WHERE r.type <> 'collection'
        SQL,
      \implode(', ', \array_map(static fn (string $column): string => \sprintf('"%s"', $column), $columns)),
      \implode(', ', \array_map(static fn (string $column): string => \sprintf('t."%s"', $column), $columns)),
    ));
    $target->executeStatement('INSERT INTO main.image_license (uuid, image_id, license) SELECT uuid, uuid, license FROM source.media WHERE license IS NOT NULL');
  }

  private function keeps(string $table, string $column, Connection $target): bool {
    return $target->fetchOne('SELECT COUNT(*) FROM pragma_table_info(?, \'source\') WHERE name = ?', [$table, $column]) > 0;
  }

  /**
   * @return list<string>
   */
  private function shared(Connection $target, string $table): array {
    if (!\in_array($table, ['image', 'collection'], true)) {
      return [];
    }

    /** @var list<string> $columns */
    $columns = $target->fetchFirstColumn(
      <<<'SQL'
        SELECT name FROM pragma_table_info(?, 'main')
        WHERE name IN (SELECT name FROM pragma_table_info('resource', 'source'))
          AND name NOT IN (SELECT name FROM pragma_table_info(?, 'source'))
        SQL,
      [$table, $table],
    );

    return $columns;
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
