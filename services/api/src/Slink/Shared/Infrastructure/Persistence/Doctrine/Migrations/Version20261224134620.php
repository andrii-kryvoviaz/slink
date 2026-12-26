<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Rebuild\Integrity;

final class Version20261224134620 extends AbstractMigration {
  use Integrity;

  public function getDescription(): string {
    return 'Point share at its resource by a foreign key and drop the shareable type';
  }

  public function up(Schema $schema): void {
    $this->addSql('DELETE FROM short_url WHERE share_id IN (SELECT uuid FROM share WHERE shareable_id NOT IN (SELECT uuid FROM resource))');
    $this->addSql('DELETE FROM share WHERE shareable_id NOT IN (SELECT uuid FROM resource)');

    $this->addSql('CREATE TEMPORARY TABLE __temp__share AS SELECT uuid, shareable_id, target_url, created_at, is_published, expires_at, password_hash, version FROM share');
    $this->addSql('DROP TABLE share');
    $this->addSql('CREATE TABLE share (uuid CHAR(36) NOT NULL, resource_id CHAR(36) NOT NULL, target_url VARCHAR(2048) NOT NULL, created_at DATETIME NOT NULL, is_published BOOLEAN DEFAULT 0 NOT NULL, expires_at DATETIME DEFAULT NULL, password_hash VARCHAR(255) DEFAULT NULL, version INTEGER DEFAULT 1 NOT NULL, PRIMARY KEY (uuid), CONSTRAINT FK_EF069D5A89329D25 FOREIGN KEY (resource_id) REFERENCES resource (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('INSERT INTO share (uuid, resource_id, target_url, created_at, is_published, expires_at, password_hash, version) SELECT uuid, shareable_id, target_url, created_at, is_published, expires_at, password_hash, version FROM __temp__share');
    $this->addSql('DROP TABLE __temp__share');
    $this->addSql('CREATE INDEX idx_share_target_url ON share (target_url)');
    $this->addSql('CREATE INDEX idx_share_listing ON share (is_published, created_at, uuid)');
    $this->addSql('CREATE INDEX idx_share_expires_at ON share (expires_at)');
    $this->addSql('CREATE INDEX idx_share_resource ON share (resource_id)');
  }

  public function down(Schema $schema): void {
    $this->throwIrreversibleMigrationException('The shareable type cannot be rebuilt from the resource it points at.');
  }
}
