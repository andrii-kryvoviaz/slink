<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Integration\Console\Boot\RunsBootCommand;

#[Group('sc-2140')]
final class DryRunTest extends KernelTestCase {
  use MigratesFromBaseline;
  use RunsBootCommand;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string COLLECTION = '40000000-0000-4000-8000-000000000001';
  private const string COMMENT = '60000000-0000-4000-8000-000000000001';
  private const string SHORT_URL = 'a0000000-0000-4000-8000-000000000001';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  private string $file = '';

  protected function tearDown(): void {
    parent::tearDown();

    if ($this->file !== '') {
      new Filesystem()->remove($this->file);
    }
  }

  #[Test]
  public function aDryRunOnALegacyDatabaseWithOrphansListsTheCleanupAndChangesNoRow(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $this->seedOrphans($legacy);
    $before = $this->rows($legacy);
    $this->file = $this->allocate() . '.sql';

    [$status, $output] = $this->consoleResult([
      'command' => 'doctrine:migrations:migrate',
      '--em' => 'read_model',
      '--dry-run' => true,
      '--write-sql' => $this->file,
    ]);

    self::assertSame(0, $status, $output);
    self::assertSame($before, $this->rows($legacy));
    self::assertStringContainsString('DELETE FROM short_url WHERE', new Filesystem()->readFile($this->file));
  }

  private function seedOrphans(Connection $connection): void {
    $this->seedUser($connection, self::OWNER, 'owner');
    $this->seedImage($connection, self::IMAGE, self::MISSING);
    $this->seedCollection($connection, self::COLLECTION, self::MISSING);
    $this->seedComment($connection, self::COMMENT, self::MISSING, self::OWNER);
    $connection->insert('short_url', ['uuid' => self::SHORT_URL, 'share_id' => self::MISSING, 'short_code' => 'orphan']);
  }

  /**
   * @return array<string, list<array<string, mixed>>>
   */
  private function rows(Connection $connection): array {
    /** @var list<string> $tables */
    $tables = $connection->fetchFirstColumn("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name");
    $rows = [];

    foreach ($tables as $table) {
      $rows[$table] = $connection->fetchAllAssociative(\sprintf('SELECT * FROM "%s"', $table));
    }

    return $rows;
  }
}
