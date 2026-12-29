<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Rebuild\Integrity;

final class Version20261224171634 extends AbstractMigration {
  use Integrity;

  public function getDescription(): string {
    return 'Point bookmark, comment and notification at their resource by a cascading foreign key';
  }

  public function up(Schema $schema): void {
    $this->addSql('CREATE TEMPORARY TABLE __temp__bookmark AS SELECT uuid, user_id, image_id, created_at, version FROM bookmark');
    $this->addSql('DROP TABLE bookmark');
    $this->addSql('CREATE TABLE bookmark (uuid CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, resource_id CHAR(36) NOT NULL, created_at DATETIME NOT NULL, version INTEGER DEFAULT 1 NOT NULL, PRIMARY KEY (uuid), CONSTRAINT FK_DA62921DA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (uuid) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_DA62921D89329D25 FOREIGN KEY (resource_id) REFERENCES resource (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('INSERT INTO bookmark (uuid, user_id, resource_id, created_at, version) SELECT uuid, user_id, image_id, created_at, version FROM __temp__bookmark');
    $this->addSql('DROP TABLE __temp__bookmark');
    $this->addSql('CREATE UNIQUE INDEX unique_user_resource_bookmark ON bookmark (user_id, resource_id)');
    $this->addSql('CREATE INDEX idx_bookmark_resource ON bookmark (resource_id)');
    $this->addSql('CREATE INDEX idx_bookmark_user_created ON bookmark (user_id, created_at)');
    $this->addSql('CREATE INDEX IDX_DA62921DA76ED395 ON bookmark (user_id)');

    $this->addSql('CREATE TEMPORARY TABLE __temp__comment AS SELECT uuid, referenced_comment_id, image_id, user_id, content, created_at, updated_at, deleted_at, version FROM comment');
    $this->addSql('DROP TABLE comment');
    $this->addSql('CREATE TABLE comment (uuid CHAR(36) NOT NULL, referenced_comment_id CHAR(36) DEFAULT NULL, resource_id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, content CLOB NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, version INTEGER DEFAULT 1 NOT NULL, PRIMARY KEY (uuid), CONSTRAINT FK_9474526C18AE5D55 FOREIGN KEY (referenced_comment_id) REFERENCES comment (uuid) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_9474526C89329D25 FOREIGN KEY (resource_id) REFERENCES resource (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_9474526CA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (uuid) NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('INSERT INTO comment (uuid, referenced_comment_id, resource_id, user_id, content, created_at, updated_at, deleted_at, version) SELECT uuid, referenced_comment_id, image_id, user_id, content, created_at, updated_at, deleted_at, version FROM __temp__comment');
    $this->addSql('DROP TABLE __temp__comment');
    $this->addSql('CREATE INDEX IDX_9474526C89329D25 ON comment (resource_id)');
    $this->addSql('CREATE INDEX idx_comment_resource_created ON comment (resource_id, created_at)');
    $this->addSql('CREATE INDEX idx_comment_user ON comment (user_id)');
    $this->addSql('CREATE INDEX idx_comment_referenced ON comment (referenced_comment_id)');

    $this->addSql('CREATE TEMPORARY TABLE __temp__notification AS SELECT uuid, user_id, reference_id, related_comment_id, actor_id, type, created_at, is_read, read_at, version FROM notification');
    $this->addSql('DROP TABLE notification');
    $this->addSql('CREATE TABLE notification (uuid CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, resource_id CHAR(36) NOT NULL, related_comment_id CHAR(36) DEFAULT NULL, actor_id CHAR(36) DEFAULT NULL, type VARCHAR(50) NOT NULL, created_at DATETIME NOT NULL, is_read BOOLEAN NOT NULL, read_at DATETIME DEFAULT NULL, version INTEGER DEFAULT 1 NOT NULL, PRIMARY KEY (uuid), CONSTRAINT FK_BF5476CAA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (uuid) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_BF5476CA89329D25 FOREIGN KEY (resource_id) REFERENCES resource (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_BF5476CA72A475A3 FOREIGN KEY (related_comment_id) REFERENCES comment (uuid) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_BF5476CA10DAF24A FOREIGN KEY (actor_id) REFERENCES "user" (uuid) NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('INSERT INTO notification (uuid, user_id, resource_id, related_comment_id, actor_id, type, created_at, is_read, read_at, version) SELECT uuid, user_id, reference_id, related_comment_id, actor_id, type, created_at, is_read, read_at, version FROM __temp__notification');
    $this->addSql('DROP TABLE __temp__notification');
    $this->addSql('CREATE INDEX idx_notification_user_created ON notification (user_id, created_at)');
    $this->addSql('CREATE INDEX idx_notification_user_read_created ON notification (user_id, is_read, created_at)');
    $this->addSql('CREATE INDEX IDX_BF5476CA10DAF24A ON notification (actor_id)');
    $this->addSql('CREATE INDEX IDX_BF5476CA72A475A3 ON notification (related_comment_id)');
    $this->addSql('CREATE INDEX IDX_BF5476CA89329D25 ON notification (resource_id)');
    $this->addSql('CREATE INDEX IDX_BF5476CAA76ED395 ON notification (user_id)');
  }

  public function down(Schema $schema): void {
    $this->throwIrreversibleMigrationException('The image references cannot be rebuilt from the resource they point at.');
  }
}
