<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('sc-1716')]
final class ExploreRaceTest extends KernelTestCase {
  use SeedsExplore;

  #[\Override]
  protected static function getKernelClass(): string {
    return ListeningKernel::class;
  }

  #[Test]
  public function anImageMadePrivateWhileTheMigrationRunsIsNotInExplore(): void {
    $this->seedLegacy();
    $attempts = 0;
    $hidden = false;
    $this->afterEveryStatement(function (\PDO $writer) use (&$attempts, &$hidden): void {
      $attempts++;

      try {
        $hidden = $writer->exec(\sprintf(
          "UPDATE image SET is_public = 0 WHERE uuid = '%1\$s' AND is_public = 1 AND EXISTS (SELECT 1 FROM item i JOIN feed f ON f.uuid = i.root_id WHERE f.type = 'explore' AND i.resource_id = '%1\$s')",
          self::PUBLIC_IMAGE,
        )) === 1 || $hidden;
      } catch (\PDOException) {
        return;
      }
    });

    $head = $this->migrate();

    self::assertGreaterThan(0, $attempts);
    self::assertCount(1, $this->exploreFeeds($head));
    self::assertSame(!$hidden, \in_array(self::PUBLIC_IMAGE, \array_column($this->exploreItems($head), 'resource_id'), true));
  }

  #[Test]
  public function anImageMadePrivateJustBeforeTheBackfillIsNotInExplore(): void {
    $this->seedLegacy();
    $hidden = false;
    $this->afterEveryStatement(function (\PDO $writer) use (&$hidden): void {
      try {
        $hidden = $writer->exec(\sprintf("UPDATE image SET is_public = 0 WHERE uuid = '%s' AND is_public = 1", self::PUBLIC_IMAGE)) === 1 || $hidden;
      } catch (\PDOException) {
        return;
      }
    });

    $head = $this->migrate();

    self::assertTrue($hidden);
    self::assertSame([self::THEIR_IMAGE, self::GUEST_IMAGE], \array_column($this->exploreItems($head), 'resource_id'));
  }

  #[After]
  protected function stopListening(): void {
    StatementListener::listen(null);
  }

  private function afterEveryStatement(\Closure $write): void {
    $writer = new \PDO('sqlite:' . $this->database);
    $writer->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $writer->setAttribute(\PDO::ATTR_TIMEOUT, 0);
    StatementListener::listen(static fn () => $write($writer));
  }
}
