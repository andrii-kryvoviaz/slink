<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Tools\DsnParser;
use Psr\Log\LoggerInterface;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class Migration20261223231045 implements DataMigrationInterface {
  private const int BATCH_SIZE = 500;
  private const int FLAGS = ENT_QUOTES | ENT_HTML5;
  private const string STORE_URL = 'sqlite:////app/var/data/slink_store.db';

  private const array IMAGE_EVENTS = [
    'slink.image.domain.event.image_was_created',
    'slink.image.domain.event.image_attributes_was_updated',
  ];

  private const array COLLECTION_EVENTS = [
    'slink.collection.domain.event.collection_was_created',
    'slink.collection.domain.event.collection_was_updated',
  ];

  private const array USER_EVENTS = [
    'slink.user.domain.event.user_was_created',
    'slink.user.domain.event.user_display_name_was_changed',
  ];

  public function __construct(
    #[\SensitiveParameter]
    #[Autowire('%env(default::resolve:ES_DATABASE_URL)%')]
    private ?string $storeUrl,
    private Connection $connection,
    private LoggerInterface $logger,
  ) {}

  public function up(): void {
    $changes = $this->readChanges();

    if ($changes === []) {
      return;
    }

    $this->connection->executeStatement('DROP INDEX UNIQ_8D93D649F85E0677');

    foreach ($changes as ['table' => $table, 'column' => $column, 'id' => $id, 'text' => $text]) {
      $this->connection->update(sprintf('"%s"', $table), [$column => $text], ['uuid' => $id]);
    }

    $this->connection->executeStatement('CREATE UNIQUE INDEX UNIQ_8D93D649F85E0677 ON "user" (username)');
  }

  public function down(): void {}

  public function getDescription(): string {
    return 'Restore user text as typed from the old event store';
  }

  /**
   * @return list<array{table: string, column: string, id: string, text: string}>
   */
  private function readChanges(): array {
    try {
      $path = $this->storePath();

      if ($path === null || !\is_file($path)) {
        $this->warnWhenUsersExist();

        return [];
      }

      return iterator_to_array($this->changes($path), false);
    } catch (\Throwable $exception) {
      $this->logger->warning('The old event store could not be read: ' . $exception->getMessage());

      return [];
    }
  }

  private function warnWhenUsersExist(): void {
    if ($this->connection->fetchOne('SELECT 1 FROM "user" LIMIT 1')) {
      $this->logger->warning('The old event store was not found. User text is kept as it is stored.');
    }
  }

  /**
   * @return \Generator<array{table: string, column: string, id: string, text: string}>
   */
  private function changes(string $path): \Generator {
    $store = new \Pdo\Sqlite('sqlite:' . $path, null, null, [
      \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
      \Pdo\Sqlite::ATTR_OPEN_FLAGS => \Pdo\Sqlite::OPEN_READONLY,
    ]);

    yield from $this->restore($store, 'image', 'description', '$.payload.attributes.description', self::IMAGE_EVENTS);
    yield from $this->restore($store, 'image', 'alt', '$.payload.attributes.alt', self::IMAGE_EVENTS);
    yield from $this->repairCollections($store, 'name', '$.payload.name');
    yield from $this->repairCollections($store, 'description', '$.payload.description');
    yield from $this->restore($store, 'user', 'display_name', '$.payload.displayName', self::USER_EVENTS);
    yield from $this->restore($store, 'user', 'username', '$.payload.username', self::USER_EVENTS);
  }

  /**
   * @param list<string> $events
   * @return \Generator<array{table: string, column: string, id: string, text: string}>
   */
  private function restore(\PDO $store, string $table, string $column, string $path, array $events): \Generator {
    foreach ($this->batches($table, $column) as $rows) {
      foreach ($this->latest($store, array_keys($rows), $path, $events) as $id => $typed) {
        if ($rows[$id] !== $typed && $this->isForm($rows[$id], $typed)) {
          yield ['table' => $table, 'column' => $column, 'id' => $id, 'text' => $typed];
        }
      }
    }
  }

  /**
   * @return \Generator<array{table: string, column: string, id: string, text: string}>
   */
  private function repairCollections(\PDO $store, string $column, string $path): \Generator {
    foreach ($this->batches('collection', $column) as $rows) {
      $latest = [];
      $typed = [];

      foreach ($this->collectionTexts($store, array_keys($rows), $path) as ['id' => $id, 'text' => $text]) {
        $latest[$id] = $text;
        $typed[$id] = $this->undoEcho($typed[$id] ?? null, $text);
      }

      foreach ($typed as $id => $text) {
        if ($rows[$id] !== $text && $this->isCurrent($rows[$id], $latest[$id], $text)) {
          yield ['table' => 'collection', 'column' => $column, 'id' => $id, 'text' => $text];
        }
      }
    }
  }

  /**
   * @return \Generator<non-empty-array<string, string>>
   */
  private function batches(string $table, string $column): \Generator {
    $rows = $this->rows($table, $column, '');

    while ($rows !== []) {
      yield $rows;

      $rows = $this->rows($table, $column, (string) array_key_last($rows));
    }
  }

  /**
   * @return array<string, string>
   */
  private function rows(string $table, string $column, string $after): array {
    /** @var array<string, string> */
    return $this->connection->fetchAllKeyValue(
      sprintf('SELECT uuid, %2$s FROM "%1$s" WHERE uuid > ? AND %2$s <> \'\' ORDER BY uuid LIMIT %3$d', $table, $column, self::BATCH_SIZE),
      [$after],
    );
  }

  /**
   * @param list<string> $ids
   * @param list<string> $events
   * @return array<string, string>
   */
  private function latest(\PDO $store, array $ids, string $path, array $events): array {
    $statement = $store->prepare(<<<'SQL'
      SELECT value, (
        SELECT json_extract(payload, :path) FROM event_store
        WHERE aggregate_root_id = value
          AND json_extract(payload, '$.headers.__event_type') IN (SELECT value FROM json_each(:events))
          AND json_extract(payload, :path) IS NOT NULL
        ORDER BY version DESC
        LIMIT 1
      )
      FROM json_each(:ids)
      SQL);
    $statement->execute([
      'ids' => json_encode($ids, JSON_THROW_ON_ERROR),
      'path' => $path,
      'events' => json_encode($events, JSON_THROW_ON_ERROR),
    ]);

    /** @var array<string, string|null> $typed */
    $typed = $statement->fetchAll(\PDO::FETCH_KEY_PAIR);

    return array_filter($typed, is_string(...));
  }

  /**
   * @param list<string> $ids
   * @return list<array{id: string, text: string}>
   */
  private function collectionTexts(\PDO $store, array $ids, string $path): array {
    $statement = $store->prepare(<<<'SQL'
      SELECT aggregate_root_id AS id, json_extract(payload, :path) AS text
      FROM event_store
      WHERE aggregate_root_id IN (SELECT value FROM json_each(:ids))
        AND json_extract(payload, '$.headers.__event_type') IN (SELECT value FROM json_each(:events))
        AND json_extract(payload, :path) IS NOT NULL
      ORDER BY aggregate_root_id, version
      SQL);
    $statement->execute([
      'ids' => json_encode($ids, JSON_THROW_ON_ERROR),
      'path' => $path,
      'events' => json_encode(self::COLLECTION_EVENTS, JSON_THROW_ON_ERROR),
    ]);

    /** @var list<array{id: string, text: string}> */
    return $statement->fetchAll(\PDO::FETCH_ASSOC);
  }

  private function undoEcho(?string $typed, string $next): string {
    if ($typed !== null && $next === $this->escape($typed)) {
      return $typed;
    }

    return $next;
  }

  private function isCurrent(string $stored, string $latest, string $typed): bool {
    return $stored === $latest || $this->isForm($stored, $latest) || $this->isForm($stored, $typed);
  }

  private function isForm(string $stored, string $typed): bool {
    return $stored === html_entity_decode($typed, self::FLAGS) || $stored === $this->escape($typed);
  }

  private function escape(string $text): string {
    return htmlspecialchars(html_entity_decode($text, self::FLAGS), self::FLAGS);
  }

  private function storePath(): ?string {
    $params = new DsnParser()->parse($this->storeUrl ?: self::STORE_URL);
    $path = $params['path'] ?? null;

    if (!empty($params['memory']) || !\is_string($path) || $path === '') {
      return null;
    }

    return $path;
  }
}
