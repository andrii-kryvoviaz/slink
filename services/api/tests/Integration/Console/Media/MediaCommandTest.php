<?php

declare(strict_types=1);

namespace Tests\Integration\Console\Media;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Application\Boot\BootStatus;
use Slink\Shared\Application\Boot\BootStepInterface;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationRunner;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20260416032039;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Tests\Integration\Console\Boot\RunsBootCommand;
use Tests\Integration\Http\HttpTestCase;
use Tests\Support\ResolvesContracts;

#[Group('sc-1225')]
final class MediaCommandTest extends HttpTestCase {
  use ResolvesContracts;
  use RunsBootCommand;

  private const string HASH_STEP = 'Slink\\Shared\\Application\\Boot\\Step\\MediaHashIntegrityStep';

  #[Test]
  #[TestWith(['calculate-missing-hashes'])]
  #[TestWith(['chunked-upload:gc'])]
  public function theMediaCommandNameResolvesToTheMediaCommand(string $command): void {
    self::assertNotNull(self::$kernel);
    $application = new Application(self::$kernel);

    self::assertSame('media:' . $command, $application->find('image:' . $command)->getName());
    self::assertSame('media:' . $command, $application->find('media:' . $command)->getName());
  }

  #[Test]
  #[TestWith(['image:calculate-missing-hashes'])]
  #[TestWith(['media:calculate-missing-hashes'])]
  public function eitherNameCalculatesTheMissingHashes(string $command): void {
    [$mediaId, $hash] = $this->uploadWithoutHash();

    [$status, $output] = $this->consoleResult(['command' => $command]);

    self::assertSame(0, $status, $output);
    self::assertSame($hash, $this->storedHash($mediaId));
  }

  #[Test]
  #[TestWith(['0'])]
  #[TestWith(['-5'])]
  #[TestWith(['many'])]
  #[TestWith([''])]
  public function aBatchSizeBelowOneIsRefused(string $size): void {
    [$mediaId] = $this->uploadWithoutHash();

    [$status, $output] = $this->consoleResult(['command' => 'media:calculate-missing-hashes', '--batch-size' => $size]);

    self::assertNotSame(0, $status);
    self::assertStringContainsString('The batch size must be a whole number of at least 1.', $output);
    self::assertSame('', $this->storedHash($mediaId));
  }

  #[Test]
  public function bootReportsTheMediaHashStep(): void {
    [$mediaId, $hash] = $this->uploadWithoutHash();

    $step = $this->contract(self::HASH_STEP);
    self::assertTrue(\is_a($step, BootStepInterface::class, true));

    $result = $this->bootReport()->resultOf($step);

    self::assertNotNull($result);
    self::assertSame([BootStatus::Applied, '1 hashed'], [$result->status, $result->detail]);
    self::assertSame($hash, $this->storedHash($mediaId));
  }

  #[Test]
  #[RunInSeparateProcess]
  public function aFirstBootHashesTheImagesItsDataMigrationsLoaded(): void {
    self::assertTrue(new \ReflectionClass(MediaMetadata::class)->isReadOnly(), 'Precondition: readonly is enforced.');
    [$mediaId, $hash] = $this->uploadWithoutHash();
    /** @var DataMigrationRunner $runner */
    $runner = static::getContainer()->get(DataMigrationRunner::class);
    self::assertContains(Migration20260416032039::class, \array_map(\get_class(...), $runner->getPending()));

    $report = $this->bootReport();

    self::assertSame([], $report->details(BootStatus::Fail));
    self::assertSame($hash, $this->storedHash($mediaId));
  }

  /**
   * @return array{string, string}
   */
  private function uploadWithoutHash(): array {
    $this->createUser('owner@local.test', 'owneruser', self::PASSWORD);
    $mediaId = $this->uploadImage($this->login('owneruser', self::PASSWORD), false);
    $hash = $this->storedHash($mediaId);
    self::assertSame(40, \strlen($hash));
    $this->connection()->executeStatement('UPDATE media SET sha1_hash = NULL WHERE uuid = ?', [$mediaId]);
    $this->entityManager()->clear();

    return [$mediaId, $hash];
  }

  private function entityManager(): EntityManagerInterface {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager;
  }

  private function storedHash(string $mediaId): string {
    return (string) $this->connection()->fetchOne('SELECT sha1_hash FROM media WHERE uuid = ?', [$mediaId]);
  }
}
