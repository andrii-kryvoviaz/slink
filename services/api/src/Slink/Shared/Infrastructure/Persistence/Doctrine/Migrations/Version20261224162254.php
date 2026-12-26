<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224162254 extends AbstractMigration {
  public function getDescription(): string {
    return 'Create the feed and item tables and move collection items into them';
  }

  public function up(Schema $schema): void {
    $this->addSql('CREATE TABLE feed (uuid CHAR(36) NOT NULL, type VARCHAR(16) NOT NULL, name VARCHAR(105) DEFAULT NULL, root_id CHAR(36) DEFAULT NULL, PRIMARY KEY(uuid), CONSTRAINT FK_FEED_ROOT FOREIGN KEY (root_id) REFERENCES feed (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('CREATE INDEX IDX_234044AB79066886 ON feed (root_id)');
    $this->addSql('CREATE TABLE item (uuid CHAR(36) NOT NULL, feed_id CHAR(36) NOT NULL, root_id CHAR(36) NOT NULL, resource_id CHAR(36) DEFAULT NULL, group_id CHAR(36) DEFAULT NULL, position DOUBLE PRECISION NOT NULL, added_by CHAR(36) DEFAULT NULL, added_at DATETIME NOT NULL, PRIMARY KEY(uuid), CONSTRAINT CHECK_ITEM_TARGET CHECK ((resource_id IS NULL AND group_id IS NOT NULL) OR (resource_id IS NOT NULL AND group_id IS NULL)), CONSTRAINT FK_ITEM_FEED FOREIGN KEY (feed_id) REFERENCES feed (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_ITEM_ROOT FOREIGN KEY (root_id) REFERENCES feed (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_ITEM_RESOURCE FOREIGN KEY (resource_id) REFERENCES resource (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_ITEM_GROUP FOREIGN KEY (group_id) REFERENCES feed (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_ITEM_ADDED_BY FOREIGN KEY (added_by) REFERENCES "user" (uuid) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('CREATE INDEX idx_item_feed_position ON item (feed_id, position)');
    $this->addSql('CREATE INDEX idx_item_feed_added_at ON item (feed_id, added_at)');
    $this->addSql('CREATE UNIQUE INDEX unique_item_resource ON item (root_id, resource_id)');
    $this->addSql('CREATE UNIQUE INDEX unique_item_group ON item (group_id)');
    $this->addSql('CREATE INDEX IDX_1F1B251E51A5BC03 ON item (feed_id)');
    $this->addSql('CREATE INDEX IDX_1F1B251E79066886 ON item (root_id)');
    $this->addSql('CREATE INDEX IDX_1F1B251E89329D25 ON item (resource_id)');
    $this->addSql('CREATE INDEX IDX_1F1B251E699B6BAF ON item (added_by)');

    $this->addSql("INSERT INTO feed (uuid, type, name, root_id) SELECT uuid, 'collection', NULL, NULL FROM \"collection\"");
    $this->addSql('INSERT INTO item (uuid, feed_id, root_id, resource_id, group_id, position, added_by, added_at) SELECT ci.uuid, ci.collection_id, ci.collection_id, ci.item_id, NULL, ci.position, owner.user_id, ci.added_at FROM collection_item ci JOIN resource media ON media.uuid = ci.item_id JOIN resource owner ON owner.uuid = ci.collection_id');
    $this->addSql('DROP TABLE collection_item');
  }

  public function down(Schema $schema): void {
    $this->throwIrreversibleMigrationException('The collection items moved to feed and item cannot be copied back safely.');
  }
}
