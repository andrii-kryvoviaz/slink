<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1212')]
final class IndexSnapshotTest extends KernelTestCase {
  use MigratesFromBaseline;

  /**
   * @return iterable<string, array{string}>
   */
  public static function definitions(): iterable {
    yield 'predicate' => ["(status) WHERE status = 'active'"];
    yield 'direction' => ['(status DESC)'];
    yield 'collation' => ['(status COLLATE NOCASE)'];
    yield 'expression' => ['(lower(status))'];
  }

  #[Test]
  #[DataProvider('definitions')]
  public function aChangedIndexDefinitionIsReportedWithItsTable(string $definition): void {
    $this->start(Baseline::empty());
    $head = $this->migrate();
    $head->executeStatement('DROP INDEX idx_user_status');
    $head->executeStatement('CREATE INDEX idx_user_status ON "user" ' . $definition);

    $differences = new SchemaSnapshot()->differences($head);

    self::assertCount(1, $differences);
    self::assertStringContainsString('table user: indexes idx_user_status changed', $differences[0]);
    self::assertStringContainsString($definition, $differences[0]);
  }
}
