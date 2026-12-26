<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Rebuild\Integrity;

final class Version20261225192020 extends AbstractMigration {
  use Integrity;

  public function getDescription(): string {
    return 'Move the file facts, text and licence of images onto the media table and drop image and image_license';
  }

  public function up(Schema $schema): void {
    $this->addSql('CREATE TABLE media (uuid CHAR(36) NOT NULL, file_name VARCHAR(255) NOT NULL, mime_type VARCHAR(255) NOT NULL, size INTEGER NOT NULL, kind CLOB NOT NULL, sha1_hash VARCHAR(40) DEFAULT NULL, description VARCHAR(255) NOT NULL, alt VARCHAR(255) DEFAULT \'\' NOT NULL, updated_at DATETIME DEFAULT NULL, license VARCHAR(32) DEFAULT NULL, version INTEGER DEFAULT 1 NOT NULL, PRIMARY KEY (uuid), CONSTRAINT FK_6A2CA10CD17F50A6 FOREIGN KEY (uuid) REFERENCES resource (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('INSERT INTO media (uuid, file_name, mime_type, size, kind, sha1_hash, description, alt, updated_at, license, version) SELECT image.uuid, image.file_name, image.mime_type, image.size, json_object(\'type\', \'image\', \'width\', CAST(image.width AS INTEGER), \'height\', CAST(image.height AS INTEGER)), image.sha1_hash, image.description, image.alt, image.updated_at, image_license.license, image.version FROM image LEFT JOIN image_license ON image_license.image_id = image.uuid');
    $this->addSql('DROP TABLE image_license');
    $this->addSql('DROP TABLE image');
  }

  public function down(Schema $schema): void {
    $this->throwIrreversibleMigrationException('The image columns and licences now live on media and cannot be copied back safely.');
  }
}
