<?php

declare(strict_types=1);

namespace Tests\Integration\Migration\Probe;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version99990101000000 extends AbstractMigration {
  public function up(Schema $schema): void {
    $this->addSql('CREATE TABLE probe_parent (id INTEGER NOT NULL PRIMARY KEY)');
    $this->addSql('CREATE TABLE probe_child (parent_id INTEGER NOT NULL REFERENCES probe_parent (id) ON DELETE CASCADE)');
    $this->addSql('INSERT INTO probe_parent (id) VALUES (1)');
    $this->addSql('INSERT INTO probe_child (parent_id) VALUES (1)');
    $this->addSql('CREATE TABLE probe_rebuilt (id INTEGER NOT NULL PRIMARY KEY, name VARCHAR(16) DEFAULT NULL)');
    $this->addSql('INSERT INTO probe_rebuilt (id) SELECT id FROM probe_parent');
    $this->addSql('DROP TABLE probe_parent');
    $this->addSql('ALTER TABLE probe_rebuilt RENAME TO probe_parent');
  }
}
