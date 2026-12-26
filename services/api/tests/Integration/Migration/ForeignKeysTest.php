<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1212')]
final class ForeignKeysTest extends KernelTestCase {
  use MigratesFromBaseline;

  private const string ORPHAN = '44444444-4444-4444-8444-444444444444';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  #[\Override]
  protected static function getKernelClass(): string {
    return EnforcingKernel::class;
  }

  #[Test]
  public function anOrphanIsSeededWithKeysOffAndMigratedWithTheKeysTheApplicationEnforces(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    self::assertEquals(0, $legacy->fetchOne('PRAGMA foreign_keys'));
    $legacy->insert('short_url', [
      'uuid' => self::ORPHAN,
      'share_id' => self::MISSING,
      'short_code' => 'orphan',
    ]);

    $head = $this->migrate();

    self::assertEquals(1, $head->fetchOne('PRAGMA foreign_keys'));
    self::assertSame([self::ORPHAN], $head->fetchFirstColumn('SELECT uuid FROM short_url'));
  }
}
