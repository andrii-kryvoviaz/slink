<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261128000000;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-2140')]
final class LaterMigrationTest extends KernelTestCase {
  use MigratesFromBaseline;

  #[\Override]
  protected static function getKernelClass(): string {
    return ProbeKernel::class;
  }

  #[Test]
  public function aLaterRebuildKeepsTheChildRows(): void {
    $this->start(Baseline::version(Version20261128000000::class));

    $head = $this->migrate();

    self::assertEquals([1], $head->fetchFirstColumn('SELECT parent_id FROM probe_child'));
    self::assertEquals(1, $head->fetchOne('PRAGMA foreign_keys'));
  }
}
