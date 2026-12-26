<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\Migrations\Exception\AbortMigration;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\Integration\Console\Boot\RunsBootCommand;

#[Group('sc-1212')]
final class ForeignKeysTest extends KernelTestCase {
  use MigratesFromBaseline;
  use RunsBootCommand;
  use SeedsRows;

  private const string USER = '10000000-0000-4000-8000-000000000001';
  private const string IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string TAG = '30000000-0000-4000-8000-000000000001';
  private const string COLLECTION = '40000000-0000-4000-8000-000000000001';
  private const string ITEM = '50000000-0000-4000-8000-000000000001';
  private const string COMMENT = '60000000-0000-4000-8000-000000000001';
  private const string ORPHAN = '44444444-4444-4444-8444-444444444444';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  #[\Override]
  protected static function getKernelClass(): string {
    return EnforcingKernel::class;
  }

  #[Test]
  #[Group('sc-2140')]
  public function anOrphanIsSeededWithKeysOffAndMigratedWithTheKeysTheApplicationEnforces(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    self::assertEquals(0, $legacy->fetchOne('PRAGMA foreign_keys'));
    $legacy->insert('short_url', [
      'uuid' => self::ORPHAN,
      'share_id' => self::MISSING,
      'short_code' => 'orphan',
    ]);

    self::assertSame([self::ORPHAN], $legacy->fetchFirstColumn('SELECT uuid FROM short_url'));

    $head = $this->migrate();

    self::assertEquals(1, $head->fetchOne('PRAGMA foreign_keys'));
    self::assertSame([], $head->fetchFirstColumn('SELECT uuid FROM short_url'));
  }

  #[Test]
  public function migratingAllOrNothingIsRefusedBeforeAnyRowIsLost(): void {
    $legacy = $this->start(Baseline::release('v1.14.8'));
    $this->seedUser($legacy, self::USER, 'owner');
    $this->seedImage($legacy, self::IMAGE, self::USER);
    $this->seedTag($legacy, self::TAG, self::USER);
    $legacy->insert('image_to_tag', ['image_id' => self::IMAGE, 'tag_id' => self::TAG]);
    $this->seedComment($legacy, self::COMMENT, self::IMAGE, self::USER);
    $this->seedCollection($legacy, self::COLLECTION, self::USER);
    $this->seedItem($legacy, self::ITEM, self::COLLECTION, self::IMAGE);
    $legacy->executeStatement('PRAGMA foreign_keys = ON');
    $refusal = null;

    try {
      $this->consoleResult(['command' => 'doctrine:migrations:migrate', '--all-or-nothing' => true]);
    } catch (AbortMigration $abort) {
      $refusal = $abort->getMessage();
    }

    self::assertSame('Foreign keys stay on inside a transaction, run the migrations without --all-or-nothing.', $refusal);
    self::assertSame([self::USER], $legacy->fetchFirstColumn('SELECT uuid FROM "user"'));
    self::assertSame([self::IMAGE], $legacy->fetchFirstColumn('SELECT uuid FROM image'));
    self::assertSame([self::TAG], $legacy->fetchFirstColumn('SELECT tag_id FROM image_to_tag WHERE image_id = ?', [self::IMAGE]));
    self::assertSame([self::COMMENT], $legacy->fetchFirstColumn('SELECT uuid FROM comment WHERE image_id = ?', [self::IMAGE]));
    self::assertSame([self::COLLECTION], $legacy->fetchFirstColumn('SELECT uuid FROM collection'));
    self::assertSame([self::ITEM], $legacy->fetchFirstColumn('SELECT uuid FROM collection_item WHERE item_id = ?', [self::IMAGE]));
  }
}
