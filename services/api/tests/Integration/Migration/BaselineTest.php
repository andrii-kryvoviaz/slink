<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Console\Boot\RollsBackToPreviousRelease;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1212')]
final class BaselineTest extends HttpTestCase {
  use RollsBackToPreviousRelease;

  #[Test]
  public function rollingBackKeepsTheRowsOnTheSchemaOfTheRelease(): void {
    $ownerId = $this->createUser('rollback-owner@local.test', 'rollbackowner', self::PASSWORD);

    $this->rollBackToPreviousRelease();

    self::assertSame([$ownerId], $this->connection()->fetchFirstColumn('SELECT uuid FROM "user"'));
    $schema = new SchemaSnapshot()->capture($this->connection());
    self::assertSame(new SchemaSnapshot()->capture($this->start(Baseline::release('v1.14.8'))), $schema);
  }

  #[Test]
  public function aVersionThatIsNotAnAvailableMigrationIsRefused(): void {
    $this->expectException(AssertionFailedError::class);
    $this->expectExceptionMessage('Version20261031113024 is not an available migration');

    $this->start(Baseline::version('Version20261031113024'));
  }

  #[Test]
  public function startingTwiceLeavesNoDatabaseBehindAndRestoresTheConfiguredOne(): void {
    $configured = \getenv('DATABASE_URL');
    $first = $this->path($this->start(Baseline::empty()));
    $second = $this->path($this->start(Baseline::empty()));
    self::assertNotSame($first, $second);

    $this->discard();

    self::assertFileDoesNotExist($first);
    self::assertFileDoesNotExist($second);
    self::assertSame($configured, \getenv('DATABASE_URL'));
    self::assertSame($configured, $_SERVER['DATABASE_URL']);
  }
}
