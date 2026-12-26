<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Application\Boot\Step;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Application\Boot\BootContext;
use Slink\Shared\Application\Boot\BootStatus;
use Slink\Shared\Application\Boot\Step\DatabaseProvisionStep;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;

#[Group('sc-1687')]
final class DatabaseProvisionStepTest extends KernelTestCase {
  /**
   * @return iterable<string, array{'pdo_pgsql'|'pdo_mysql', non-empty-string}>
   */
  public static function otherDrivers(): iterable {
    yield 'PostgreSQL' => ['pdo_pgsql', '/pgsql|postgres/i'];
    yield 'MySQL' => ['pdo_mysql', '/mysql/i'];
  }

  /**
   * @param 'pdo_pgsql'|'pdo_mysql' $driver
   * @param non-empty-string $named
   */
  #[Test]
  #[DataProvider('otherDrivers')]
  public function aDriverOtherThanSqliteFailsWithoutRunningACommandOrConnecting(string $driver, string $named): void {
    $connection = DriverManager::getConnection([
      'driver' => $driver,
      'host' => '127.0.0.1',
      'port' => 1,
      'dbname' => 'slink',
      'user' => 'slink',
      'password' => 'slink',
    ]);
    $registry = $this->createStub(Registry::class);
    $registry->method('getConnection')->willReturn($connection);
    $executed = false;
    $create = new Command('doctrine:database:create');
    $create->setCode(static function () use (&$executed): int {
      $executed = true;

      return Command::SUCCESS;
    });
    $application = new Application();
    $application->addCommand($create);

    static::getContainer()->set('doctrine', $registry);
    $step = static::getContainer()->get(DatabaseProvisionStep::class);
    self::assertInstanceOf(DatabaseProvisionStep::class, $step);

    $result = $step->run(new BootContext($application));

    self::assertSame(BootStatus::Fail, $result->status);
    self::assertMatchesRegularExpression($named, (string) $result->detail);
    self::assertMatchesRegularExpression('/\bonly\b.*SQLite|SQLite.*\bonly\b/is', (string) $result->detail);
    self::assertFalse($connection->isConnected());
    self::assertFalse($executed);
  }
}
