<?php

declare(strict_types=1);

namespace Tests\Integration\Slink\Shared\Infrastructure\Persistence\Doctrine\Middleware;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SqliteTest extends KernelTestCase {
  private string $_file;

  private Connection $_connection;

  protected function setUp(): void {
    $this->_file = \sys_get_temp_dir() . '/slink_sqlite_' . \bin2hex(\random_bytes(6)) . '.db';
    $this->_connection = $this->connect();

    $this->_connection->executeStatement('CREATE TABLE counter (value INTEGER NOT NULL)');
    $this->_connection->executeStatement('INSERT INTO counter (value) VALUES (0), (0)');
  }

  protected function tearDown(): void {
    $this->_connection->close();
    parent::tearDown();

    foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
      @\unlink($this->_file . $suffix);
    }
  }

  #[Test]
  public function itCommitsAReadThenWriteTransactionWhileAnotherWriterIsActive(): void {
    $writer = $this->connect([\PDO::ATTR_TIMEOUT => 0]);

    $this->_connection->beginTransaction();
    $value = (int) $this->_connection->fetchOne('SELECT MAX(value) FROM counter');

    try {
      $writer->beginTransaction();
      $writer->executeStatement('UPDATE counter SET value = 10');
    } catch (LockWaitTimeoutException) {
    }

    try {
      $this->_connection->executeStatement('UPDATE counter SET value = ?', [$value + 1]);
      $this->_connection->commit();
    } finally {
      $writer->close();
    }

    self::assertSame(1, (int) $this->_connection->fetchOne('SELECT MAX(value) FROM counter'));
  }

  #[Test]
  public function itCommitsAWriteWhileAReaderStreamsRows(): void {
    $writer = $this->connect([\PDO::ATTR_TIMEOUT => 0]);
    $rows = $this->_connection->executeQuery('SELECT value FROM counter');
    $rows->fetchOne();

    $writer->executeStatement('UPDATE counter SET value = 5');
    $rows->free();

    self::assertSame(5, (int) $this->_connection->fetchOne('SELECT MIN(value) FROM counter'));
  }

  /**
   * @param array<int, mixed> $options
   */
  private function connect(array $options = []): Connection {
    /** @var ManagerRegistry $registry */
    $registry = self::getContainer()->get('doctrine');
    /** @var Connection $connection */
    $connection = $registry->getConnection('read_model');

    return DriverManager::getConnection(
      ['driver' => 'pdo_sqlite', 'path' => $this->_file, 'driverOptions' => $options],
      $connection->getConfiguration(),
    );
  }
}
