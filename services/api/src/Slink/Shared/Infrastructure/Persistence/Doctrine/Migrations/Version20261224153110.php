<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Rebuild\Integrity;

final class Version20261224153110 extends AbstractMigration {
  use Integrity;

  public function getDescription(): string {
    return 'Move the image tag links onto resource_tag, keyed by the resource they tag';
  }

  public function up(Schema $schema): void {
    $this->addSql('CREATE TABLE resource_tag (resource_id CHAR(36) NOT NULL, tag_id CHAR(36) NOT NULL, PRIMARY KEY(resource_id, tag_id), CONSTRAINT FK_23D039CA89329D25 FOREIGN KEY (resource_id) REFERENCES resource (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_23D039CABAD26311 FOREIGN KEY (tag_id) REFERENCES tag (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('CREATE INDEX IDX_23D039CA89329D25 ON resource_tag (resource_id)');
    $this->addSql('CREATE INDEX IDX_23D039CABAD26311 ON resource_tag (tag_id)');
    $this->addSql('INSERT INTO resource_tag (resource_id, tag_id) SELECT image_id, tag_id FROM image_to_tag');
    $this->addSql('DROP TABLE image_to_tag');
  }

  public function down(Schema $schema): void {
    $this->throwIrreversibleMigrationException('The image tag links now live on resource_tag and cannot be copied back safely.');
  }
}
