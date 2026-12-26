<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Application\Boot\Step;

use Doctrine\DBAL\DriverManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Boot\BootContext;
use Slink\Shared\Application\Boot\BootStatus;
use Slink\Shared\Application\Boot\Step\DatabaseCopyStep;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261031113024;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261128000000;
use Symfony\Component\Console\Application;
use Symfony\Component\Filesystem\Filesystem;

#[Group('sc-1687')]
final class DatabaseCopyStepTest extends TestCase {
  private string $directory;

  protected function setUp(): void {
    $this->directory = \sys_get_temp_dir() . '/slink-copy-step-' . \bin2hex(\random_bytes(6));
    \mkdir($this->directory);
  }

  protected function tearDown(): void {
    new Filesystem()->remove($this->directory);
  }

  /**
   * @return iterable<string, array{list<class-string>, BootStatus, list<string>}>
   */
  public static function databases(): iterable {
    yield 'from 1.x' => [[Version20261128000000::class], BootStatus::Applied, ['slink.1.x.db', 'slink.db']];
    yield 'already upgraded' => [
      [Version20261128000000::class, Version20261031113024::class],
      BootStatus::Skipped,
      ['slink.db'],
    ];
    yield 'fresh' => [[], BootStatus::Skipped, ['slink.db']];
  }

  /**
   * @param list<class-string> $executed
   * @param list<string> $files
   */
  #[Test]
  #[DataProvider('databases')]
  public function onlyADatabaseStillWaitingForTheFirstMajorMigrationIsCopied(array $executed, BootStatus $status, array $files): void {
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->directory . '/slink.db']);
    $connection->executeStatement('CREATE TABLE doctrine_migration_versions (version VARCHAR(191) PRIMARY KEY)');

    foreach ($executed as $version) {
      $connection->insert('doctrine_migration_versions', ['version' => $version]);
    }

    $registry = $this->createStub(ManagerRegistry::class);
    $registry->method('getConnection')->willReturn($connection);

    $result = new DatabaseCopyStep($registry, new Filesystem())->run(new BootContext(new Application()));

    self::assertSame($status, $result->status);
    self::assertSame($files, \array_values(\array_diff((array) \scandir($this->directory), ['.', '..'])));
  }

  #[Test]
  public function theMessageTellsHowToGoBackToTheCopyItMade(): void {
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->directory . '/data.sqlite']);
    $connection->executeStatement('CREATE TABLE doctrine_migration_versions (version VARCHAR(191) PRIMARY KEY)');
    $connection->insert('doctrine_migration_versions', ['version' => Version20261128000000::class]);
    \touch($this->directory . '/data.1.x.sqlite');
    $registry = $this->createStub(ManagerRegistry::class);
    $registry->method('getConnection')->willReturn($connection);

    $result = new DatabaseCopyStep($registry, new Filesystem())->run(new BootContext(new Application()));

    self::assertSame(\sprintf('database copied to %s/data.1.x.2.sqlite', $this->directory), $result->detail);
    self::assertSame(
      'to go back to 1.x: stop the app, delete data.sqlite, data.sqlite-wal and data.sqlite-shm, then copy data.1.x.2.sqlite to data.sqlite',
      $result->verboseOutput,
    );
  }
}
