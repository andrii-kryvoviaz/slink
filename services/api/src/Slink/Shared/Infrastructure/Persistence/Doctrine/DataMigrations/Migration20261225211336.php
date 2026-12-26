<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations;

use Doctrine\DBAL\Connection;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationInterface;

final class Migration20261225211336 implements DataMigrationInterface {
  public function __construct(
    private readonly Connection $connection,
  ) {}

  public function up(): void {
    if (!$this->connection->createSchemaManager()->tablesExist(['message_queue'])) {
      return;
    }

    $this->connection->executeStatement(
      "DELETE FROM message_queue WHERE queue_name IN ('feed', 'feed_failed') AND body LIKE :retired",
      ['retired' => '%ImageFeedChanged%'],
    );
  }

  public function down(): void {}

  public function getDescription(): string {
    return 'Delete the queued and failed feed messages of the retired ImageFeedChanged class';
  }
}
