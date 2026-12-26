<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Boot\Step;

use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Slink\Shared\Application\Boot\BootCategory;
use Slink\Shared\Application\Boot\BootContext;
use Slink\Shared\Application\Boot\BootResult;
use Slink\Shared\Application\Boot\BootStepInterface;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261031113024;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Filesystem\Filesystem;

#[AsTaggedItem(priority: 95)]
final readonly class DatabaseCopyStep implements BootStepInterface {
  public function __construct(
    private ManagerRegistry $registry,
    private Filesystem $filesystem,
  ) {}

  public function label(): string {
    return 'database copy';
  }

  public function category(): BootCategory {
    return BootCategory::Boot;
  }

  public function run(BootContext $context): BootResult {
    /** @var Connection $connection */
    $connection = $this->registry->getConnection('read_model');
    $path = $connection->getParams()['path'] ?? null;

    if ($path === null || !$this->awaitsUpgrade($connection)) {
      return BootResult::skipped('no 1.x database to copy');
    }

    $copy = $this->target($path);
    $partial = $copy . '.part';

    try {
      $this->filesystem->remove($partial);
      $connection->executeStatement('VACUUM INTO ?', [$partial]);
      $this->filesystem->rename($partial, $copy);
    } catch (\Throwable $e) {
      $this->filesystem->remove($partial);

      return BootResult::fail(sprintf('could not copy the database to %s: %s', $copy, $e->getMessage()));
    }

    return BootResult::applied(
      sprintf('database copied to %s', $copy),
      sprintf(
        'to go back to 1.x: stop the app, delete %1$s, %1$s-wal and %1$s-shm, then copy %2$s to %1$s',
        basename($path),
        basename($copy),
      ),
    );
  }

  private function awaitsUpgrade(Connection $connection): bool {
    if (!$connection->createSchemaManager()->tableExists('doctrine_migration_versions')) {
      return false;
    }

    $executed = $connection->fetchFirstColumn('SELECT version FROM doctrine_migration_versions');

    return $executed !== [] && !in_array(Version20261031113024::class, $executed, true);
  }

  private function target(string $path): string {
    $file = pathinfo($path);
    $stem = sprintf('%s/%s.1.x', $file['dirname'] ?? '.', $file['filename']);
    $extension = '';

    if (isset($file['extension'])) {
      $extension = '.' . $file['extension'];
    }

    $copy = $stem . $extension;

    for ($number = 2; $this->filesystem->exists($copy); $number++) {
      $copy = sprintf('%s.%d%s', $stem, $number, $extension);
    }

    return $copy;
  }
}
