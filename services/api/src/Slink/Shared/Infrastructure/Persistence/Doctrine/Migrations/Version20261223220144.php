<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Rebuild\Integrity;

final class Version20261223220144 extends AbstractMigration {
  use Integrity;

  public function getDescription(): string {
    return 'Create the resource table for images and collections and move the shared facts onto it';
  }

  public function up(Schema $schema): void {
    $this->addSql('CREATE TABLE resource (uuid CHAR(36) NOT NULL, type VARCHAR(16) NOT NULL, user_id CHAR(36) DEFAULT NULL, views INTEGER DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY(uuid), CONSTRAINT FK_BC91F416A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (uuid) NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('CREATE INDEX idx_resource_user_created_at ON resource (user_id, created_at)');
    $this->addSql('CREATE INDEX idx_resource_type ON resource (type)');
    $this->addSql('CREATE INDEX IDX_BC91F416A76ED395 ON resource (user_id)');
    $this->addSql("INSERT INTO resource (uuid, type, user_id, views, created_at) SELECT uuid, 'image', user_id, views, created_at FROM image");
    $this->addSql("INSERT INTO resource (uuid, type, user_id, views, created_at) SELECT uuid, 'collection', user_id, 0, created_at FROM \"collection\"");

    $this->addSql('CREATE TEMPORARY TABLE __temp__image AS SELECT uuid, file_name, description, is_public, updated_at, size, mime_type, width, height, sha1_hash, version, alt FROM image');
    $this->addSql('DROP TABLE image');
    $this->addSql('CREATE TABLE image (uuid CHAR(36) NOT NULL, file_name VARCHAR(255) NOT NULL, description VARCHAR(255) NOT NULL, is_public BOOLEAN NOT NULL, updated_at DATETIME DEFAULT NULL, size INTEGER NOT NULL, mime_type VARCHAR(255) NOT NULL, width INTEGER NOT NULL, height INTEGER NOT NULL, sha1_hash VARCHAR(40) DEFAULT NULL, version INTEGER DEFAULT 1 NOT NULL, alt VARCHAR(255) DEFAULT \'\' NOT NULL, PRIMARY KEY (uuid), CONSTRAINT FK_C53D045FD17F50A6 FOREIGN KEY (uuid) REFERENCES resource (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('INSERT INTO image (uuid, file_name, description, is_public, updated_at, size, mime_type, width, height, sha1_hash, version, alt) SELECT uuid, file_name, description, is_public, updated_at, size, mime_type, width, height, sha1_hash, version, alt FROM __temp__image');
    $this->addSql('DROP TABLE __temp__image');

    $this->addSql('CREATE TEMPORARY TABLE __temp__collection AS SELECT uuid, name, description, updated_at, version FROM "collection"');
    $this->addSql('DROP TABLE "collection"');
    $this->addSql('CREATE TABLE "collection" (uuid CHAR(36) NOT NULL, name VARCHAR(105) NOT NULL, description VARCHAR(500) NOT NULL, updated_at DATETIME DEFAULT NULL, version INTEGER DEFAULT 1 NOT NULL, PRIMARY KEY (uuid), CONSTRAINT FK_FC4D6532D17F50A6 FOREIGN KEY (uuid) REFERENCES resource (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('INSERT INTO "collection" (uuid, name, description, updated_at, version) SELECT uuid, name, description, updated_at, version FROM __temp__collection');
    $this->addSql('DROP TABLE __temp__collection');
  }

  public function down(Schema $schema): void {
    $this->throwIrreversibleMigrationException('The owner and creation time moved to resource cannot be copied back safely.');
  }
}
