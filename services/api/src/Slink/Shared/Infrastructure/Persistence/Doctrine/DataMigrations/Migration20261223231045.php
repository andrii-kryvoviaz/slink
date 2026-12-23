<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Slink\Collection\Domain\Repository\CollectionStoreRepositoryInterface;
use Slink\Collection\Domain\ValueObject\CollectionDescription;
use Slink\Collection\Domain\ValueObject\CollectionName;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class Migration20261223231045 implements DataMigrationInterface {
  private const int BATCH_SIZE = 500;
  private const int FLAGS = ENT_QUOTES | ENT_HTML5;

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
    private Connection $connection,
    #[Autowire(service: 'doctrine.dbal.event_store_connection')]
    private Connection $eventStore,
    private CollectionStoreRepositoryInterface $collectionStore,
    private EntityManagerInterface $entityManager,
  ) {}

  public function up(): void {
    $this->repairCollections();

    $this->restore('image', 'description', '$.payload.attributes.description', self::IMAGE_EVENTS);
    $this->restore('image', 'alt', '$.payload.attributes.alt', self::IMAGE_EVENTS);
    $this->restore('collection', 'name', '$.payload.name', self::COLLECTION_EVENTS);
    $this->restore('collection', 'description', '$.payload.description', self::COLLECTION_EVENTS);
    $this->restore('user', 'display_name', '$.payload.displayName', self::USER_EVENTS);

    $this->connection->executeStatement('DROP INDEX UNIQ_8D93D649F85E0677');
    $this->restore('user', 'username', '$.payload.username', self::USER_EVENTS);
    $this->connection->executeStatement('CREATE UNIQUE INDEX UNIQ_8D93D649F85E0677 ON "user" (username)');
  }

  public function down(): void {}

  public function getDescription(): string {
    return 'Restore user text as typed from the event store';
  }

  private function repairCollections(): void {
    $ids = $this->connection->fetchFirstColumn('SELECT uuid FROM collection');

    foreach (array_chunk($ids, self::BATCH_SIZE) as $batch) {
      $latest = [];
      $typed = [];

      foreach ($this->collectionTexts($batch) as ['id' => $id, 'name' => $name, 'description' => $description]) {
        $latest[$id] = [$name, $description];
        $typed[$id] = [
          $this->undoEcho($typed[$id][0] ?? null, $name),
          $this->undoEcho($typed[$id][1] ?? null, $description),
        ];
      }

      foreach ($typed as $id => [$name, $description]) {
        if ($latest[$id] === [$name, $description]) {
          continue;
        }

        $collection = $this->collectionStore->get(ID::fromString($id));
        $collection->update(CollectionName::fromString($name), CollectionDescription::fromString($description));
        $this->collectionStore->store($collection);
      }
    }

    $this->entityManager->flush();
  }

  /**
   * @param list<mixed> $ids
   * @return list<array{id: string, name: string, description: string}>
   */
  private function collectionTexts(array $ids): array {
    /** @var list<array{id: string, name: string, description: string}> */
    return $this->eventStore->fetchAllAssociative(
      <<<'SQL'
        SELECT
          aggregate_root_id AS id,
          json_extract(payload, '$.payload.name') AS name,
          json_extract(payload, '$.payload.description') AS description
        FROM event_store
        WHERE aggregate_root_id IN (:ids)
          AND json_extract(payload, '$.headers.__event_type') IN (:events)
        ORDER BY aggregate_root_id, version
        SQL,
      ['ids' => $ids, 'events' => self::COLLECTION_EVENTS],
      ['ids' => ArrayParameterType::STRING, 'events' => ArrayParameterType::STRING],
    );
  }

  private function undoEcho(?string $typed, string $next): string {
    if ($typed !== null && $next === $this->escape($typed)) {
      return $typed;
    }

    return $next;
  }

  /**
   * @param list<string> $events
   */
  private function restore(string $table, string $column, string $path, array $events): void {
    $rows = $this->rows($table, $column, '');

    while ($rows !== []) {
      foreach ($this->typed(array_keys($rows), $path, $events) as $id => $typed) {
        if ($rows[$id] !== $typed && $this->isForm($rows[$id], $typed)) {
          $this->connection->update(sprintf('"%s"', $table), [$column => $typed], ['uuid' => $id]);
        }
      }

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
  private function typed(array $ids, string $path, array $events): array {
    /** @var array<string, string|null> $typed */
    $typed = $this->eventStore->fetchAllKeyValue(
      <<<'SQL'
        SELECT value, (
          SELECT json_extract(payload, :path) FROM event_store
          WHERE aggregate_root_id = value
            AND json_extract(payload, '$.headers.__event_type') IN (:events)
            AND json_extract(payload, :path) IS NOT NULL
          ORDER BY version DESC
          LIMIT 1
        )
        FROM json_each(:ids)
        SQL,
      ['ids' => json_encode($ids, JSON_THROW_ON_ERROR), 'path' => $path, 'events' => $events],
      ['events' => ArrayParameterType::STRING],
    );

    return array_filter($typed, is_string(...));
  }

  private function isForm(string $stored, string $typed): bool {
    return $stored === html_entity_decode($typed, self::FLAGS) || $stored === $this->escape($typed);
  }

  private function escape(string $text): string {
    return htmlspecialchars(html_entity_decode($text, self::FLAGS), self::FLAGS);
  }
}
