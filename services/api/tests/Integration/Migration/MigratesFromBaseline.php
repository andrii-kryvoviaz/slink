<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\AvailableMigration;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\Attributes\After;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationRunner;

trait MigratesFromBaseline {
  private ?string $database = null;
  private string $configured = '';
  private int $enforced = 0;

  private function start(Baseline $baseline): Connection {
    $this->discard();
    $this->configured = (string) ($_SERVER['DATABASE_URL'] ?? '');
    $this->database = $this->allocate();
    $this->point('sqlite:///' . $this->database);

    self::ensureKernelShutdown();
    static::bootKernel(['environment' => 'test']);

    $factory = $this->factory();
    $connection = $factory->getConnection();
    $this->enforced = (int) $connection->fetchOne('PRAGMA foreign_keys');
    $this->execute($factory, $this->select($factory, $baseline));
    $connection->executeStatement('PRAGMA foreign_keys = OFF');

    return $connection;
  }

  private function migrate(bool $data = false): Connection {
    $factory = $this->factory();
    $connection = $factory->getConnection();
    $connection->executeStatement(\sprintf('PRAGMA foreign_keys = %d', $this->enforced));
    $this->execute($factory, $this->versions($factory->getMigrationStatusCalculator()->getNewMigrations()->getItems()));

    if ($data) {
      $this->process();
    }

    return $connection;
  }

  /**
   * @return list<string>
   */
  private function pending(): array {
    $factory = $this->factory();

    return \array_values(\array_map(
      static fn (AvailableMigration $migration): string => (string) $migration->getVersion(),
      $factory->getMigrationStatusCalculator()->getNewMigrations()->getItems(),
    ));
  }

  /**
   * @return list<Version>
   */
  private function select(DependencyFactory $factory, Baseline $baseline): array {
    if ($baseline->through === null) {
      return [];
    }

    $migrations = $factory->getMigrationPlanCalculator()->getMigrations()->getItems();
    $available = \array_map(\strval(...), $this->versions($migrations));

    foreach ([$baseline->through, ...$baseline->without] as $version) {
      self::assertContains($version, $available, \sprintf('%s is not an available migration', $version));
    }

    return $this->versions(\array_filter(
      $migrations,
      static fn (AvailableMigration $migration): bool => \strcmp((string) $migration->getVersion(), $baseline->through) <= 0
        && !\in_array((string) $migration->getVersion(), $baseline->without, true),
    ));
  }

  /**
   * @param array<AvailableMigration> $migrations
   * @return list<Version>
   */
  private function versions(array $migrations): array {
    return \array_values(\array_map(static fn (AvailableMigration $migration): Version => $migration->getVersion(), $migrations));
  }

  /**
   * @param list<Version> $versions
   */
  private function execute(DependencyFactory $factory, array $versions): void {
    if ($versions === []) {
      return;
    }

    $plan = $factory->getMigrationPlanCalculator()->getPlanForVersions($versions, Direction::UP);
    $factory->getMigrator()->migrate($plan, new MigratorConfiguration());
  }

  private function process(): void {
    $runner = static::getContainer()->get(DataMigrationRunner::class);
    self::assertInstanceOf(DataMigrationRunner::class, $runner);

    foreach ($runner->getPending() as $migration) {
      $runner->execute($migration);
    }
  }

  private function factory(): DependencyFactory {
    $factory = static::getContainer()->get('doctrine.migrations.dependency_factory');
    self::assertInstanceOf(DependencyFactory::class, $factory);
    $factory->getMetadataStorage()->ensureInitialized();

    return $factory;
  }

  private function allocate(): string {
    $directory = \dirname(__DIR__, 3) . '/var/functional-test/baseline';

    if (!\is_dir($directory)) {
      \mkdir($directory, 0777, true);
    }

    return $directory . '/' . \uniqid('', true) . '.db';
  }

  private function point(string $url): void {
    if ($url === '') {
      unset($_ENV['DATABASE_URL'], $_SERVER['DATABASE_URL']);
      \putenv('DATABASE_URL');

      return;
    }

    $_ENV['DATABASE_URL'] = $url;
    $_SERVER['DATABASE_URL'] = $url;
    \putenv('DATABASE_URL=' . $url);
  }

  private function path(Connection $connection): string {
    $path = $connection->getParams()['path'] ?? null;
    self::assertIsString($path);

    return $path;
  }

  #[After]
  protected function discard(): void {
    if ($this->database === null) {
      return;
    }

    foreach (['', '-wal', '-shm'] as $suffix) {
      @\unlink($this->database . $suffix);
    }

    $this->point($this->configured);
    $this->database = null;
  }
}
