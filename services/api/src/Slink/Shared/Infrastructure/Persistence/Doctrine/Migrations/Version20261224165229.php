<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224165229 extends AbstractMigration {
  public function getDescription(): string {
    return 'Add token version to user table';
  }

  public function up(Schema $schema): void {
    $this->addSql('ALTER TABLE "user" ADD COLUMN token_version INTEGER DEFAULT 0 NOT NULL');
  }

  public function down(Schema $schema): void {
    $this->addSql('ALTER TABLE "user" DROP COLUMN token_version');
  }
}
