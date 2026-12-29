<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1212')]
final class SchemaSnapshotTest extends KernelTestCase {
  use MigratesFromBaseline;

  #[Test]
  public function theMigratedSchemaMatchesTheCommittedSnapshot(): void {
    $head = $this->head();

    self::assertSame([], new SchemaSnapshot()->differences($head));
  }

  #[Test]
  public function anAddedColumnIsReportedWithItsTable(): void {
    $head = $this->head();
    $head->executeStatement('ALTER TABLE "user" ADD COLUMN probe_column TEXT DEFAULT NULL');

    $this->assertReported(['user', 'probe_column'], new SchemaSnapshot()->differences($head));
  }

  #[Test]
  public function aDroppedIndexIsReportedWithItsTable(): void {
    $head = $this->head();
    $head->executeStatement('DROP INDEX idx_user_status');

    $this->assertReported(['user', 'idx_user_status'], new SchemaSnapshot()->differences($head));
  }

  #[Test]
  public function aChangedDeleteActionIsReportedWithItsTable(): void {
    $head = $this->head();
    $head->executeStatement('PRAGMA writable_schema = ON');
    $head->executeStatement(
      "UPDATE sqlite_master SET sql = replace(sql, 'ON DELETE CASCADE', 'ON DELETE SET NULL') WHERE name = 'short_url'",
    );
    $head->executeStatement('PRAGMA writable_schema = RESET');
    self::assertSame(
      'SET NULL',
      $head->fetchOne("SELECT on_delete FROM pragma_foreign_key_list('short_url')"),
    );

    $this->assertReported(['short_url', 'SET NULL'], new SchemaSnapshot()->differences($head));
  }

  private function head(): Connection {
    $this->start(Baseline::empty());

    return $this->migrate();
  }

  /**
   * @param list<string> $names
   * @param list<string> $differences
   */
  private function assertReported(array $names, array $differences): void {
    self::assertNotSame([], $differences);

    foreach ($names as $name) {
      self::assertStringContainsString($name, \implode("\n", $differences));
    }
  }
}
