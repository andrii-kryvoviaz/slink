<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Migrations\Version20261031202314;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1219')]
final class BookmarkCountRevertTest extends KernelTestCase {
  use MigratesFromBaseline;
  use SeedsRows;

  private const string OWNER = '10000000-0000-4000-8000-000000000001';
  private const string NON_OWNER = '10000000-0000-4000-8000-000000000002';
  private const string IMAGE = '20000000-0000-4000-8000-000000000001';
  private const string OTHER_IMAGE = '20000000-0000-4000-8000-000000000002';
  private const string BOOKMARK = '30000000-0000-4000-8000-000000000001';

  #[Test]
  public function theCountIsRestoredWhileBookmarksStillReferenceTheImage(): void {
    $connection = $this->start(Baseline::version(Version20261031202314::class));
    $this->seedUser($connection, self::OWNER, 'owner');
    $this->seedUser($connection, self::NON_OWNER, 'nonowner');
    $this->seedImage($connection, self::IMAGE, self::OWNER);
    $this->seedImage($connection, self::OTHER_IMAGE, self::OWNER);
    $this->seedBookmark($connection, self::BOOKMARK, self::NON_OWNER, self::IMAGE);

    self::ensureKernelShutdown();
    static::bootKernel(['environment' => 'test']);

    $factory = $this->factory();
    $plan = $factory->getMigrationPlanCalculator()->getPlanForVersions(
      [new Version(Version20261031202314::class)],
      Direction::DOWN,
    );
    $factory->getMigrator()->migrate($plan, new MigratorConfiguration());

    self::assertEquals(
      [self::IMAGE => 1, self::OTHER_IMAGE => 0],
      $factory->getConnection()->fetchAllKeyValue('SELECT uuid, bookmark_count FROM image'),
    );
  }
}
