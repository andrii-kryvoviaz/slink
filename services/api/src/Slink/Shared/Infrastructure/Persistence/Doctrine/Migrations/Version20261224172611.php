<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Slink\Shared\Domain\ValueObject\ID;

final class Version20261224172611 extends AbstractMigration {
  public function getDescription(): string {
    return 'Create the explore feed from the public images and drop the public flag';
  }

  public function up(Schema $schema): void {
    $explore = ID::generate()->toString();

    $this->addSql("CREATE UNIQUE INDEX unique_feed_explore ON feed (type) WHERE type = 'explore'");
    $this->addSql("INSERT INTO feed (uuid, type, name, root_id) VALUES (?, 'explore', NULL, NULL)", [$explore]);
    $this->addSql("INSERT INTO item (uuid, feed_id, root_id, resource_id, group_id, position, added_by, added_at) SELECT image.uuid, ?, ?, image.uuid, NULL, CAST(strftime('%s', resource.created_at) AS INTEGER) + CAST(substr(resource.created_at, 20) AS REAL), resource.user_id, resource.created_at FROM image JOIN resource ON resource.uuid = image.uuid WHERE image.is_public = 1", [$explore, $explore]);
    $this->addSql('ALTER TABLE image DROP COLUMN is_public');
  }

  public function down(Schema $schema): void {
    $this->addSql('ALTER TABLE image ADD COLUMN is_public BOOLEAN DEFAULT 0 NOT NULL');
    $this->addSql("UPDATE image SET is_public = 1 WHERE uuid IN (SELECT item.resource_id FROM item JOIN feed ON feed.uuid = item.root_id WHERE feed.type = 'explore')");
    $this->addSql("DELETE FROM item WHERE root_id IN (SELECT uuid FROM feed WHERE type = 'explore')");
    $this->addSql("DELETE FROM feed WHERE type = 'explore'");
    $this->addSql('DROP INDEX unique_feed_explore');
  }
}
