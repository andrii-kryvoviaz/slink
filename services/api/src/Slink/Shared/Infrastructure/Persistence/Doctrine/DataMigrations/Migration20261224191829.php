<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Tools\DsnParser;
use Psr\Log\LoggerInterface;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationInterface;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\ValueObject\Auth\HashedPassword;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class Migration20261224191829 implements DataMigrationInterface {
  private const string CREATED = 'slink.user.domain.event.user_was_created';
  private const string LINKED = 'slink.user.domain.event.o_auth.o_auth_account_was_linked';
  private const string EVENT_TIME = 'Y-m-d\TH:i:s.uP';
  private const string RECORDING_TIME = 'Y-m-d H:i:s.uO';
  private const string STORE_URL = 'sqlite:////app/var/data/slink_store.db';

  public function __construct(
    #[\SensitiveParameter]
    #[Autowire('%env(default::resolve:ES_DATABASE_URL)%')]
    private ?string $storeUrl,
    private Connection $connection,
    private LoggerInterface $logger,
  ) {}

  public function up(): void {
    foreach ($this->randomPasswords() as $id => $password) {
      $this->connection->executeStatement(
        'UPDATE "user" SET password = :none WHERE uuid = :id AND password = :password AND status <> :deleted',
        [
          'none' => HashedPassword::none()->toString(),
          'id' => $id,
          'password' => $password,
          'deleted' => UserStatus::Deleted->value,
        ],
      );
    }
  }

  public function down(): void {}

  public function getDescription(): string {
    return 'Remove the random password of accounts created with SSO';
  }

  /**
   * @return array<string, string>
   */
  private function randomPasswords(): array {
    try {
      return $this->read();
    } catch (\Throwable $exception) {
      $this->logger->warning('The event store could not be read: ' . $exception->getMessage());

      return [];
    }
  }

  /**
   * @return array<string, string>
   */
  private function read(): array {
    $path = $this->storePath();

    if ($path === null || !\is_file($path)) {
      return [];
    }

    $store = new \Pdo\Sqlite('sqlite:' . $path, null, null, [
      \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
      \Pdo\Sqlite::ATTR_OPEN_FLAGS => \Pdo\Sqlite::OPEN_READONLY,
    ]);
    $statement = $store->prepare(<<<'SQL'
      SELECT
        created.aggregate_root_id AS id,
        json_extract(created.payload, '$.payload.password') AS password,
        json_extract(created.payload, '$.payload.createdAt') AS created_at,
        json_extract(created.payload, '$.headers.__time_of_recording') AS recorded_at,
        json_extract(linked.payload, '$.payload.linkedAt') AS linked_at
      FROM event_store created
      JOIN event_store linked ON linked.aggregate_root_id = created.aggregate_root_id AND linked.version = 2
      WHERE created.version = 1
        AND json_extract(created.payload, '$.headers.__event_type') = :created
        AND json_extract(linked.payload, '$.headers.__event_type') = :linked
        AND NOT EXISTS (
          SELECT 1 FROM event_store later
          WHERE later.aggregate_root_id = created.aggregate_root_id
            AND json_extract(later.payload, '$.headers.__event_type') LIKE '%password%'
        )
      SQL);
    $statement->execute(['created' => self::CREATED, 'linked' => self::LINKED]);

    $passwords = [];
    foreach ($statement as $row) {
      if ($this->isCreatedWithSso((string) $row['created_at'], (string) $row['linked_at'], (string) $row['recorded_at'])) {
        $passwords[(string) $row['id']] = (string) $row['password'];
      }
    }

    return $passwords;
  }

  private function isCreatedWithSso(string $createdAt, string $linkedAt, string $recordedAt): bool {
    $created = \DateTimeImmutable::createFromFormat(self::EVENT_TIME, $createdAt);
    $linked = \DateTimeImmutable::createFromFormat(self::EVENT_TIME, $linkedAt);
    $recorded = \DateTimeImmutable::createFromFormat(self::RECORDING_TIME, $recordedAt);

    if ($created === false || $linked === false || $recorded === false) {
      return false;
    }

    return $created <= $linked && $linked <= $recorded;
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
