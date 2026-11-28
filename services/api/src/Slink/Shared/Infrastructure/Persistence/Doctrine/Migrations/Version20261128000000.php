<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128000000 extends AbstractMigration {
  public function getDescription(): string {
    return 'Add alt text to image table';
  }

  public function up(Schema $schema): void {
    $this->addSql('ALTER TABLE "image" ADD COLUMN alt VARCHAR(255) DEFAULT \'\' NOT NULL');
  }

  public function down(Schema $schema): void {
    $this->addSql('ALTER TABLE "image" DROP COLUMN alt');
  }
}
