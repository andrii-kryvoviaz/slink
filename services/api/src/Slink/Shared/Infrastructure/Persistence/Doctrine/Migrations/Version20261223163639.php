<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223163639 extends AbstractMigration {
  public function getDescription(): string {
    return 'Rebuild tag paths from the tag hierarchy';
  }

  public function up(Schema $schema): void {
    $this->addSql(<<<'SQL'
      WITH RECURSIVE tree(uuid, path) AS (
        SELECT uuid, '#' || name FROM "tag" WHERE parent_id IS NULL
        UNION ALL
        SELECT child.uuid, tree.path || '/' || child.name FROM "tag" child JOIN tree ON child.parent_id = tree.uuid
      )
      UPDATE "tag" SET path = tree.path FROM tree
      WHERE tree.uuid = "tag".uuid AND tree.path <> "tag".path
      SQL);
  }

  public function down(Schema $schema): void {
  }
}
