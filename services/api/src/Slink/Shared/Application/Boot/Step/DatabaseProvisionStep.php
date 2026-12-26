<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Boot\Step;

use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Slink\Shared\Application\Boot\BootCategory;
use Slink\Shared\Application\Boot\BootContext;
use Slink\Shared\Application\Boot\BootResult;
use Slink\Shared\Application\Boot\BootStepInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 100)]
final readonly class DatabaseProvisionStep implements BootStepInterface {
  private const DRIVERS = ['pdo_sqlite', 'sqlite3'];

  public function __construct(
    private ManagerRegistry $registry,
  ) {}

  public function label(): string {
    return 'database provisioning';
  }

  public function category(): BootCategory {
    return BootCategory::Boot;
  }

  public function run(BootContext $context): BootResult {
    /** @var Connection $connection */
    $connection = $this->registry->getConnection('read_model');
    $driver = $connection->getParams()['driver'] ?? 'unknown';

    if (!in_array($driver, self::DRIVERS, true)) {
      return BootResult::fail(sprintf('2.0 supports only SQLite, DATABASE_URL uses the %s driver', $driver));
    }

    return BootResult::upToDate('sqlite');
  }
}
