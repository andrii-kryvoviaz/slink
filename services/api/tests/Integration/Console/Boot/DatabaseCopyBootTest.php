<?php

declare(strict_types=1);

namespace Tests\Integration\Console\Boot;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Application\Boot\BootStatus;
use Slink\Shared\Application\Boot\Step\DatabaseProvisionStep;
use Slink\Shared\Application\Boot\Step\DoctrineSchemaStep;
use Slink\Shared\Application\Boot\Step\EventStoreSchemaStep;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261031113024;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1687')]
final class DatabaseCopyBootTest extends HttpTestCase {
  use RollsBackToPreviousRelease;
  use SeedsLegacyEventStore;

  private const string COPY = 'slink.1.x.db';
  private const string SECOND_COPY = 'slink.1.x.2.db';

  private ?string $installDirectory = null;

  protected function tearDown(): void {
    $this->removeLegacyStore();

    parent::tearDown();

    if ($this->installDirectory !== null) {
      \chmod($this->installDirectory, 0755);
      new Filesystem()->remove($this->installDirectory);
      $this->installDirectory = null;
    }
  }

  #[Test]
  public function aPreviousReleaseDatabaseIsCopiedBesideItAsItWasThenUpgradedAndNeverCopiedAgain(): void {
    $this->seedLegacyStore();
    $this->installPreviousRelease();
    $this->useEnv(['ES_DATABASE_URL' => $this->legacyStoreUrl()]);
    $before = $this->contents($this->installFile('slink.db'));
    $executed = $this->migrations('slink.db');
    $eventStore = $this->legacyStoreFiles();

    [$status, $output] = $this->bootResult();

    self::assertSame(0, $status, $output);
    self::assertSame([self::COPY, 'slink.db'], $this->installFiles());
    self::assertSame($before, $this->contents($this->installFile(self::COPY)));
    $added = \array_diff($this->migrations('slink.db'), $executed);
    self::assertContains(Version20261031113024::class, $added);
    self::assertSame([], \array_values(\array_intersect($added, $this->migrations(self::COPY))));
    [$upToDate, $pending] = $this->consoleResult(['command' => 'doctrine:migrations:up-to-date', '--em' => 'read_model']);
    self::assertSame(0, $upToDate, $pending);
    self::assertStringContainsString($this->installFile(self::COPY), (string) \preg_replace('/\s+/', '', $output));
    self::assertSame($eventStore, $this->legacyStoreFiles());
    $copy = \hash_file('sha256', $this->installFile(self::COPY));

    $report = $this->bootReport();

    self::assertSame([], $report->details(BootStatus::Fail));
    $this->assertNothingCopied($report);
    self::assertSame([self::COPY, 'slink.db'], $this->installFiles());
    self::assertSame($copy, \hash_file('sha256', $this->installFile(self::COPY)));
  }

  #[Test]
  public function aFreshInstallCopiesNothingAndSaysSo(): void {
    $this->useInstallDirectory();

    $report = $this->bootReport();

    self::assertSame([], $report->details(BootStatus::Fail));
    $this->assertNothingCopied($report);
    self::assertSame(['slink.db'], $this->installFiles());
  }

  #[Test]
  public function upgradingAgainFromTheRestoredCopyMakesANumberedCopyOfTheCurrentRows(): void {
    $this->installPreviousRelease();
    [$status, $output] = $this->bootResult();
    self::assertSame(0, $status, $output);
    self::assertFileExists($this->installFile(self::COPY));
    $first = \hash_file('sha256', $this->installFile(self::COPY));
    $this->useEnv([]);
    foreach (['-wal', '-shm'] as $suffix) {
      @\unlink($this->installFile('slink.db') . $suffix);
    }
    \copy($this->installFile(self::COPY), $this->installFile('slink.db'));
    $this->renameCollections($this->database('slink.db'), 'renamed after going back');
    $current = $this->contents($this->installFile('slink.db'));

    [$status, $output] = $this->bootResult();

    self::assertSame(0, $status, $output);
    self::assertSame([self::SECOND_COPY, self::COPY, 'slink.db'], $this->installFiles());
    self::assertSame($current, $this->contents($this->installFile(self::SECOND_COPY)));
    self::assertSame($first, \hash_file('sha256', $this->installFile(self::COPY)));
  }

  #[Test]
  public function aRowThatIsStillOnlyInTheWalFileIsInTheCopy(): void {
    $this->installPreviousRelease();
    $writer = $this->openWriteAheadLog();
    $this->renameCollections($writer, 'only in the wal');
    \copy($this->installFile('slink.db'), $this->installFile('main-file-alone.db'));
    self::assertNotSame(['only in the wal'], $this->collectionNames('main-file-alone.db'));
    \unlink($this->installFile('main-file-alone.db'));
    $this->useEnv([]);

    [$status, $output] = $this->bootResult();

    self::assertSame(0, $status, $output);
    self::assertFileExists($this->installFile(self::COPY));
    self::assertSame(['only in the wal'], $this->collectionNames(self::COPY));
    unset($writer);
  }

  #[Test]
  public function aCopyThatCannotBeWrittenStopsTheBootBeforeAnyMigration(): void {
    $this->installPreviousRelease();
    $writer = $this->openWriteAheadLog();
    $this->renameCollections($writer, 'kept');
    $before = $this->contents($this->installFile('slink.db'));
    $this->useEnv([]);
    $directory = $this->installDirectory();
    \chmod($directory, 0555);
    \clearstatcache();
    if (\is_writable($directory)) {
      self::markTestSkipped('Directory permissions do not stop this user from writing.');
    }

    [$status, $output] = $this->bootResult();

    \chmod($directory, 0755);
    self::assertNotSame(0, $status, $output);
    $unwrapped = (string) \preg_replace('/\s+/', '', $output);
    self::assertStringContainsString($directory . '/slink.1.x', $unwrapped);
    self::assertMatchesRegularExpression('/permission|denied|read-?only|writ|unableto|couldnot|cannot/i', $unwrapped);
    self::assertSame($before, $this->contents($this->installFile('slink.db')));
    self::assertSame(['slink.db'], $this->installFiles());
    unset($writer);
  }

  #[Test]
  public function aMigrationThatFailsAfterTheCopyLeavesThatCopyUnchangedOnTheNextBoot(): void {
    $this->installPreviousRelease();
    $this->database('slink.db')->exec(<<<'SQL'
      CREATE TRIGGER refuse_last_migration BEFORE INSERT ON doctrine_migration_versions
      WHEN NEW.version LIKE '%Version20261031202314'
      BEGIN SELECT RAISE(ABORT, 'migration refused'); END
      SQL);
    $before = $this->contents($this->installFile('slink.db'));

    [$status, $output] = $this->bootResult();

    self::assertNotSame(0, $status, $output);
    self::assertFileExists($this->installFile(self::COPY));
    self::assertSame($before, $this->contents($this->installFile(self::COPY)));
    $copy = \hash_file('sha256', $this->installFile(self::COPY));
    $this->useEnv([]);

    [$status, $output] = $this->bootResult();

    self::assertNotSame(0, $status, $output);
    self::assertSame($copy, \hash_file('sha256', $this->installFile(self::COPY)));
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function otherDatabases(): iterable {
    yield 'PostgreSQL' => ['postgresql://slink:slink@127.0.0.1:1/slink?serverVersion=16.4'];
    yield 'MySQL' => ['mysql://slink:slink@127.0.0.1:1/slink?serverVersion=8.4.0'];
  }

  #[Test]
  #[DataProvider('otherDatabases')]
  public function aDatabaseOtherThanSqliteStopsTheBootBeforeAnyMigration(string $url): void {
    \putenv('DATABASE_URL=' . $url);
    $this->useEnv(['DATABASE_URL' => $url]);

    [$status, $output] = $this->bootResult();

    self::assertNotSame(0, $status, $output);
    self::assertMatchesRegularExpression('/\bonly\b.*SQLite|SQLite.*\bonly\b/i', (string) \preg_replace('/\s+/', ' ', $output));
  }

  private function assertNothingCopied(RecordingBootReporter $report): void {
    $steps = $report->steps();
    $provision = \array_search(DatabaseProvisionStep::class, $steps, true);
    $schema = \array_search(DoctrineSchemaStep::class, $steps, true);
    self::assertIsInt($provision);
    self::assertIsInt($schema);
    $between = \array_values(\array_diff(
      \array_slice($steps, $provision + 1, $schema - $provision - 1),
      [EventStoreSchemaStep::class],
    ));
    self::assertCount(1, $between, 'Expected one copy step between provisioning and the schema migrations.');

    self::assertContains($report->resultOf($between[0])?->status, [BootStatus::Skipped, BootStatus::UpToDate]);
  }

  private function installPreviousRelease(): void {
    $this->useInstallDirectory();
    $report = $this->bootReport();
    self::assertSame([], $report->details(BootStatus::Fail));

    $this->createUser('copy-owner@local.test', 'copyowner', self::PASSWORD);
    $this->createCollection($this->login('copyowner', self::PASSWORD));
    $this->rollBackToPreviousRelease();
    $this->moveIntoInstallDirectory();
  }

  private function moveIntoInstallDirectory(): void {
    foreach (['', '-wal', '-shm'] as $suffix) {
      @\unlink($this->installFile('slink.db') . $suffix);
    }

    $this->connection()->executeStatement('VACUUM INTO ?', [$this->installFile('slink.db')]);
    $this->pointAtInstallDirectory();
  }

  private function useInstallDirectory(): void {
    $this->installDirectory = \sys_get_temp_dir() . '/slink-database-copy-' . \bin2hex(\random_bytes(6));
    \mkdir($this->installDirectory);
    $this->pointAtInstallDirectory();
  }

  private function pointAtInstallDirectory(): void {
    $databaseUrl = 'sqlite:///' . $this->installFile('slink.db');
    \putenv('DATABASE_URL=' . $databaseUrl);
    $this->useEnv(['DATABASE_URL' => $databaseUrl]);
  }

  private function installDirectory(): string {
    self::assertNotNull($this->installDirectory);

    return $this->installDirectory;
  }

  private function installFile(string $name): string {
    return $this->installDirectory() . '/' . $name;
  }

  /**
   * @return list<string>
   */
  private function installFiles(): array {
    $files = \scandir($this->installDirectory());
    self::assertIsArray($files);

    return \array_values(\array_filter(
      \array_diff($files, ['.', '..']),
      static fn (string $file): bool => \preg_match('/-(wal|shm)$/', $file) !== 1,
    ));
  }

  private function database(string $name): \PDO {
    return new \PDO('sqlite:' . $this->installFile($name), options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
  }

  private function openWriteAheadLog(): \PDO {
    $writer = $this->database('slink.db');
    $writer->exec('PRAGMA journal_mode = WAL');
    $writer->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    $writer->exec('PRAGMA wal_autocheckpoint = 0');

    return $writer;
  }

  private function renameCollections(\PDO $database, string $name): void {
    $statement = $database->prepare('UPDATE collection SET name = ?');
    self::assertNotFalse($statement);
    $statement->execute([$name]);
    self::assertSame(1, $statement->rowCount());
  }

  /**
   * @return list<mixed>
   */
  private function collectionNames(string $file): array {
    return $this->column($this->database($file), 'SELECT name FROM collection');
  }

  /**
   * @return list<mixed>
   */
  private function migrations(string $file): array {
    return $this->column($this->database($file), 'SELECT version FROM doctrine_migration_versions');
  }

  /**
   * @return list<mixed>
   */
  private function column(\PDO $database, string $query): array {
    $statement = $database->query($query);
    self::assertNotFalse($statement);

    return \array_values($statement->fetchAll(\PDO::FETCH_COLUMN));
  }

  /**
   * @return array{schema: array<mixed>, rows: array<string, list<string>>}
   */
  private function contents(string $path): array {
    self::assertFileExists($path);
    $database = new \PDO('sqlite:' . $path, options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    $schema = $database->query('SELECT type, name, sql FROM sqlite_master ORDER BY type, name');
    self::assertNotFalse($schema);
    $rows = [];

    foreach ($this->column($database, "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name") as $table) {
      self::assertIsString($table);
      $statement = $database->query(\sprintf('SELECT * FROM "%s"', $table));
      self::assertNotFalse($statement);
      $rows[$table] = \array_values(\array_map(\serialize(...), $statement->fetchAll(\PDO::FETCH_ASSOC)));
      \sort($rows[$table]);
    }

    return ['schema' => $schema->fetchAll(\PDO::FETCH_ASSOC), 'rows' => $rows];
  }
}
