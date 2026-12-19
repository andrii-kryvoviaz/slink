<?php

declare(strict_types=1);

namespace Slink\Tests\Unit\Slink\Shared\Infrastructure\Persistence\Doctrine\Middleware;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection as Dbal;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\PDO\SQLite\Driver;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Middleware\Sqlite;

final class SqliteTest extends TestCase {
  private string $path;

  protected function setUp(): void {
    $this->path = sys_get_temp_dir() . '/slink_sqlite_' . bin2hex(random_bytes(6)) . '.db';
  }

  protected function tearDown(): void {
    foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
      @unlink($this->path . $suffix);
    }
  }

  #[Test]
  public function itEnablesWalWhenEnabled(): void {
    $connection = $this->connect(true);

    $this->assertSame('wal', $this->mode($connection));
  }

  #[Test]
  public function itUsesRollbackJournalWhenDisabled(): void {
    $connection = $this->connect(false);

    $this->assertSame('delete', $this->mode($connection));
  }

  #[Test]
  public function itReturnsWalFileToRollbackJournalWhenDisabled(): void {
    $this->connect(true)->exec('CREATE TABLE sample (id INTEGER)');

    $connection = $this->connect(false);

    $this->assertSame('delete', $this->mode($connection));
  }

  #[Test]
  public function itDoesNotThrowWhenAnotherConnectionBlocksTheSwitch(): void {
    $first = $this->connect(true);
    $first->exec('CREATE TABLE sample (id INTEGER)');

    $second = $this->connect(false);

    $this->assertSame('wal', $this->mode($second));
  }

  #[Test]
  public function itCommitsAReadThenWriteTransactionWhileAnotherWriterIsActive(): void {
    $reader = $this->open();
    $reader->executeStatement('CREATE TABLE counter (value INTEGER NOT NULL)');
    $reader->executeStatement('INSERT INTO counter (value) VALUES (0), (0)');
    $writer = $this->open([\PDO::ATTR_TIMEOUT => 0]);

    $reader->beginTransaction();
    $value = (int) $reader->fetchOne('SELECT MAX(value) FROM counter');

    try {
      $writer->beginTransaction();
      $writer->executeStatement('UPDATE counter SET value = 10');
    } catch (LockWaitTimeoutException) {
    }

    try {
      $reader->executeStatement('UPDATE counter SET value = ?', [$value + 1]);
      $reader->commit();
    } finally {
      $writer->close();
    }

    $this->assertSame(1, (int) $reader->fetchOne('SELECT MAX(value) FROM counter'));
  }

  #[Test]
  public function itCommitsAWriteWhileAReaderStreamsRows(): void {
    $reader = $this->open();
    $reader->executeStatement('CREATE TABLE counter (value INTEGER NOT NULL)');
    $reader->executeStatement('INSERT INTO counter (value) VALUES (0), (0)');
    $writer = $this->open([\PDO::ATTR_TIMEOUT => 0]);
    $rows = $reader->executeQuery('SELECT value FROM counter');
    $rows->fetchOne();

    $writer->executeStatement('UPDATE counter SET value = 5');
    $rows->free();

    $this->assertSame(5, (int) $reader->fetchOne('SELECT MIN(value) FROM counter'));
  }

  private function connect(bool $wal): Connection {
    $driver = (new Sqlite($wal))->wrap(new Driver());

    return $driver->connect(['path' => $this->path]);
  }

  /**
   * @param array<int, mixed> $options
   */
  private function open(array $options = []): Dbal {
    $configuration = new Configuration();
    $configuration->setMiddlewares([new Sqlite(true)]);

    return DriverManager::getConnection(
      ['driver' => 'pdo_sqlite', 'path' => $this->path, 'driverOptions' => $options],
      $configuration,
    );
  }

  private function mode(Connection $connection): string {
    return strtolower((string) $connection->query('PRAGMA journal_mode')->fetchOne());
  }
}
