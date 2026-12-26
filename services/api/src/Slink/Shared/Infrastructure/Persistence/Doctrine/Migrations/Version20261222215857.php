<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Rebuild\Integrity;

final class Version20261222215857 extends AbstractMigration {
  use Integrity;

  public const string report = 'orphan rows cleaned';

  private const array cleanup = [
    ['image', 'UPDATE "image" SET user_id = NULL WHERE user_id NOT IN (SELECT uuid FROM "user")'],
    ['user_to_role', 'DELETE FROM user_to_role WHERE user_id NOT IN (SELECT uuid FROM "user")'],
    ['user_to_role', 'DELETE FROM user_to_role WHERE role NOT IN (SELECT role FROM user_role)'],
    ['collection', 'DELETE FROM collection WHERE user_id NOT IN (SELECT uuid FROM "user")'],
    ['collection_item', 'DELETE FROM collection_item WHERE collection_id NOT IN (SELECT uuid FROM collection)'],
    ['tag', 'DELETE FROM tag WHERE user_id NOT IN (SELECT uuid FROM "user")'],
    ['tag', 'UPDATE tag SET parent_id = NULL WHERE parent_id NOT IN (SELECT uuid FROM tag)'],
    ['image_to_tag', 'DELETE FROM image_to_tag WHERE image_id NOT IN (SELECT uuid FROM image) OR tag_id NOT IN (SELECT uuid FROM tag)'],
    ['comment', 'DELETE FROM comment WHERE image_id NOT IN (SELECT uuid FROM image) OR user_id NOT IN (SELECT uuid FROM "user")'],
    ['comment', 'UPDATE comment SET referenced_comment_id = NULL WHERE referenced_comment_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM comment AS referenced WHERE referenced.uuid = comment.referenced_comment_id AND referenced.image_id = comment.image_id)'],
    ['bookmark', 'DELETE FROM bookmark WHERE image_id NOT IN (SELECT uuid FROM image) OR user_id NOT IN (SELECT uuid FROM "user")'],
    ['notification', 'DELETE FROM notification WHERE reference_id NOT IN (SELECT uuid FROM image) OR user_id NOT IN (SELECT uuid FROM "user")'],
    ['notification', 'UPDATE notification SET actor_id = NULL WHERE actor_id NOT IN (SELECT uuid FROM "user")'],
    ['notification', 'UPDATE notification SET related_comment_id = NULL WHERE related_comment_id NOT IN (SELECT uuid FROM comment)'],
    ['short_url', 'DELETE FROM short_url WHERE share_id NOT IN (SELECT uuid FROM share)'],
  ];

  public function getDescription(): string {
    return 'Remove or clear rows that point at a missing parent, rebuild the tag paths, then cascade image deletes to comments and tag links';
  }

  public function up(Schema $schema): void {
    $this->addSql('CREATE TEMPORARY TABLE __temp__cleanup (name VARCHAR(64) NOT NULL, affected INTEGER NOT NULL)');

    foreach (self::cleanup as [$table, $sql]) {
      $this->addSql($sql);
      $this->addSql(\sprintf("INSERT INTO __temp__cleanup (name, affected) SELECT '%s', changes()", $table));
    }

    $this->addSql(<<<'SQL'
      WITH RECURSIVE tree(uuid, path) AS (
        SELECT uuid, '#' || name FROM tag WHERE parent_id IS NULL
        UNION ALL
        SELECT child.uuid, tree.path || '/' || child.name FROM tag child JOIN tree ON child.parent_id = tree.uuid
      )
      UPDATE tag SET path = tree.path FROM tree
      WHERE tree.uuid = tag.uuid AND tree.path <> tag.path
      SQL);

    $this->addSql('CREATE TEMPORARY TABLE __temp__comment AS SELECT uuid, referenced_comment_id, image_id, user_id, content, created_at, updated_at, deleted_at, version FROM "comment"');
    $this->addSql('DROP TABLE "comment"');
    $this->addSql('CREATE TABLE "comment" (uuid CHAR(36) NOT NULL --(DC2Type:uuid)
        , referenced_comment_id CHAR(36) DEFAULT NULL --(DC2Type:uuid)
        , image_id CHAR(36) NOT NULL --(DC2Type:uuid)
        , user_id CHAR(36) NOT NULL --(DC2Type:uuid)
        , content CLOB NOT NULL, created_at DATETIME NOT NULL --(DC2Type:datetime_immutable)
        , updated_at DATETIME DEFAULT NULL --(DC2Type:datetime_immutable)
        , deleted_at DATETIME DEFAULT NULL --(DC2Type:datetime_immutable)
        , version INTEGER DEFAULT 1 NOT NULL, PRIMARY KEY(uuid), CONSTRAINT FK_9474526C18AE5D55 FOREIGN KEY (referenced_comment_id) REFERENCES "comment" (uuid) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_9474526C3DA5256D FOREIGN KEY (image_id) REFERENCES "image" (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_9474526CA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (uuid) NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('INSERT INTO "comment" (uuid, referenced_comment_id, image_id, user_id, content, created_at, updated_at, deleted_at, version) SELECT uuid, referenced_comment_id, image_id, user_id, content, created_at, updated_at, deleted_at, version FROM __temp__comment');
    $this->addSql('DROP TABLE __temp__comment');
    $this->addSql('CREATE INDEX IDX_9474526C3DA5256D ON "comment" (image_id)');
    $this->addSql('CREATE INDEX idx_comment_image_created ON "comment" (image_id, created_at)');
    $this->addSql('CREATE INDEX idx_comment_user ON "comment" (user_id)');
    $this->addSql('CREATE INDEX idx_comment_referenced ON "comment" (referenced_comment_id)');

    $this->addSql('CREATE TEMPORARY TABLE __temp__image_to_tag AS SELECT image_id, tag_id FROM image_to_tag');
    $this->addSql('DROP TABLE image_to_tag');
    $this->addSql('CREATE TABLE image_to_tag (image_id CHAR(36) NOT NULL, tag_id CHAR(36) NOT NULL, PRIMARY KEY(image_id, tag_id), CONSTRAINT FK_FAA821453DA5256D FOREIGN KEY (image_id) REFERENCES "image" (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_FAA82145BAD26311 FOREIGN KEY (tag_id) REFERENCES "tag" (uuid) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
    $this->addSql('INSERT INTO image_to_tag (image_id, tag_id) SELECT image_id, tag_id FROM __temp__image_to_tag');
    $this->addSql('DROP TABLE __temp__image_to_tag');
    $this->addSql('CREATE INDEX IDX_FAA821453DA5256D ON image_to_tag (image_id)');
    $this->addSql('CREATE INDEX IDX_FAA82145BAD26311 ON image_to_tag (tag_id)');
  }

  #[\Override]
  public function postUp(Schema $schema): void {
    if (!$this->rebuilt()) {
      return;
    }

    $this->verify();

    /** @var list<string> $counts */
    $counts = $this->connection->fetchFirstColumn("SELECT name || ' ' || SUM(affected) FROM __temp__cleanup GROUP BY name ORDER BY MIN(rowid)");
    $this->connection->executeStatement('DROP TABLE __temp__cleanup');

    $this->write(\sprintf('%s: %s', self::report, \implode(', ', $counts)));
  }

  public function down(Schema $schema): void {
    $this->throwIrreversibleMigrationException('The orphan rows removed by this migration cannot be restored.');
  }
}
