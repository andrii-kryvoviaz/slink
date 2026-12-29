<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;

final readonly class SchemaSnapshot {
  private const string fixture = __DIR__ . '/../../fixtures/migration/schema.json';

  private const array sections = ['columns', 'indexes', 'foreignKeys'];

  /**
   * @return list<string>
   */
  public function differences(Connection $connection): array {
    return $this->compare($this->expected(), $this->capture($connection));
  }

  /**
   * @return array<string, array<string, array<string, mixed>>>
   */
  public function capture(Connection $connection): array {
    $snapshot = [];

    /** @var list<string> $tables */
    $tables = $connection->fetchFirstColumn(
      <<<'SQL'
        SELECT name FROM sqlite_master
        WHERE type = 'table' AND name NOT LIKE 'sqlite_%'
          AND name NOT IN ('doctrine_migration_versions', 'data_migration_versions')
        ORDER BY name
        SQL,
    );

    foreach ($tables as $table) {
      $snapshot[$table] = [
        'columns' => $this->columns($connection, $table),
        'indexes' => $this->indexes($connection, $table),
        'foreignKeys' => $this->foreignKeys($connection, $table),
      ];
    }

    return $snapshot;
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  private function columns(Connection $connection, string $table): array {
    $columns = [];

    /** @var list<array{name: string, type: string, notnull: int, dflt_value: ?string, pk: int}> $rows */
    $rows = $connection->fetchAllAssociative('SELECT name, type, "notnull", dflt_value, pk FROM pragma_table_info(?)', [$table]);

    foreach ($rows as $row) {
      $columns[$row['name']] = [
        'type' => $row['type'],
        'notNull' => (bool) $row['notnull'],
        'default' => $row['dflt_value'],
        'primaryKey' => $row['pk'],
      ];
    }

    return $columns;
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  private function indexes(Connection $connection, string $table): array {
    $indexes = [];

    /** @var list<array{name: string, unique: int, sql: ?string}> $rows */
    $rows = $connection->fetchAllAssociative(
      <<<'SQL'
        SELECT i.name, i."unique", m.sql
        FROM pragma_index_list(?) i
        JOIN sqlite_master m ON m.type = 'index' AND m.name = i.name
        ORDER BY i.seq
        SQL,
      [$table],
    );

    foreach ($rows as $row) {
      $columns = $connection->fetchAllAssociative(
        'SELECT name, "desc" AS descending, coll AS collation FROM pragma_index_xinfo(?) WHERE key = 1 ORDER BY seqno',
        [$row['name']],
      );

      $indexes[$row['name']] = [
        'unique' => (bool) $row['unique'],
        'columns' => \array_map(
          static fn (array $column): array => [...$column, 'descending' => (bool) $column['descending']],
          $columns,
        ),
        'sql' => $row['sql'],
      ];
    }

    return $indexes;
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  private function foreignKeys(Connection $connection, string $table): array {
    $grouped = [];

    /** @var list<array{id: int, seq: int, table: string, from: string, to: ?string, on_update: string, on_delete: string}> $rows */
    $rows = $connection->fetchAllAssociative(
      'SELECT id, seq, "table", "from", "to", on_update, on_delete FROM pragma_foreign_key_list(?) ORDER BY id, seq',
      [$table],
    );

    foreach ($rows as $row) {
      $grouped[$row['id']]['from'][] = $row['from'];
      $grouped[$row['id']]['to'][] = $row['to'];
      $grouped[$row['id']]['target'] = $row['table'];
      $grouped[$row['id']]['onUpdate'] = $row['on_update'];
      $grouped[$row['id']]['onDelete'] = $row['on_delete'];
    }

    $foreignKeys = [];

    foreach ($grouped as $key) {
      $foreignKeys[\implode(',', $key['from']) . ' -> ' . $key['target']] = $key;
    }

    return $foreignKeys;
  }

  /**
   * @return array<string, array<string, array<string, mixed>>>
   */
  private function expected(): array {
    $json = \file_get_contents(self::fixture);

    if ($json === false) {
      throw new \RuntimeException(\sprintf('Schema fixture %s is unreadable', self::fixture));
    }

    /** @var array<string, array<string, array<string, mixed>>> */
    return \json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
  }

  /**
   * @param array<string, array<string, array<string, mixed>>> $expected
   * @param array<string, array<string, array<string, mixed>>> $actual
   * @return list<string>
   */
  private function compare(array $expected, array $actual): array {
    $differences = [];

    foreach (\array_keys(\array_diff_key($expected, $actual)) as $table) {
      $differences[] = \sprintf('table %s is missing', $table);
    }

    foreach (\array_keys(\array_diff_key($actual, $expected)) as $table) {
      $differences[] = \sprintf('table %s is not in the fixture', $table);
    }

    foreach (\array_intersect_key($actual, $expected) as $table => $shape) {
      foreach (self::sections as $section) {
        $differences = [...$differences, ...$this->compareSection($table, $section, $expected[$table][$section] ?? [], $shape[$section])];
      }
    }

    return $differences;
  }

  /**
   * @param array<string, array<string, mixed>> $expected
   * @param array<string, array<string, mixed>> $actual
   * @return list<string>
   */
  private function compareSection(string $table, string $section, array $expected, array $actual): array {
    $differences = [];

    foreach (\array_keys(\array_diff_key($expected, $actual)) as $name) {
      $differences[] = \sprintf('table %s: %s %s is missing', $table, $section, $name);
    }

    foreach (\array_keys(\array_diff_key($actual, $expected)) as $name) {
      $differences[] = \sprintf('table %s: %s %s is not in the fixture', $table, $section, $name);
    }

    foreach (\array_intersect_key($actual, $expected) as $name => $value) {
      if ($expected[$name] === $value) {
        continue;
      }

      $differences[] = \sprintf(
        'table %s: %s %s changed from %s to %s',
        $table,
        $section,
        $name,
        \json_encode($expected[$name], \JSON_THROW_ON_ERROR),
        \json_encode($value, \JSON_THROW_ON_ERROR),
      );
    }

    return $differences;
  }
}
