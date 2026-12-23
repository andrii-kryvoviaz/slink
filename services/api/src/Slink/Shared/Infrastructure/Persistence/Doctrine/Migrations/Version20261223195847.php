<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223195847 extends AbstractMigration {
  private const array ENTITIES = [
    '&lt;' => '<',
    '&gt;' => '>',
    '&quot;' => '"',
    '&apos;' => "'",
    '&amp;' => '&',
  ];

  public function getDescription(): string {
    return 'Store user text as typed instead of HTML-escaped';
  }

  public function up(Schema $schema): void {
    $this->replaceAll(self::ENTITIES);
  }

  public function down(Schema $schema): void {
    $this->replaceAll(array_reverse(array_flip(self::ENTITIES)));
  }

  /**
   * @param array<string, string> $replacements
   */
  private function replaceAll(array $replacements): void {
    $this->replaceIn('image', 'description', $replacements);
    $this->replaceIn('image', 'alt', $replacements);
    $this->replaceIn('comment', 'content', $replacements);
    $this->replaceIn('user', 'display_name', $replacements);

    $this->addSql('DROP INDEX UNIQ_8D93D649F85E0677');
    $this->replaceIn('user', 'username', $replacements);
    $this->addSql('CREATE UNIQUE INDEX UNIQ_8D93D649F85E0677 ON "user" (username)');
  }

  /**
   * @param array<string, string> $replacements
   */
  private function replaceIn(string $table, string $column, array $replacements): void {
    $replaced = $column;

    foreach ($replacements as $search => $replace) {
      $replaced = sprintf('REPLACE(%s, %s, %s)', $replaced, $this->connection->quote($search), $this->connection->quote($replace));
    }

    $this->addSql(sprintf('UPDATE "%s" SET %s = %s WHERE %s <> %s', $table, $column, $replaced, $column, $replaced));
  }
}
