<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Media;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-2141')]
final class MediaDeletionTest extends HttpTestCase {
  use DrivesMedia;

  #[Test]
  #[TestWith(['owner'])]
  #[TestWith(['admin'])]
  #[TestWith(['batch'])]
  public function deletingAnImageRemovesEverythingThatWasKeptForIt(string $way): void {
    $this->bootParties();
    $deleted = $this->furnished();
    $other = $this->furnished();
    $deletedFile = $this->file($deleted);
    $otherFile = $this->file($other);
    $this->assertEveryPartIsThere($deleted, $deletedFile);
    $before = $this->kept($other, $otherFile);

    $this->remove($way, $deleted);

    self::assertSame(self::orphaned(), $this->kept($deleted, $deletedFile));
    self::assertSame(1, $this->queued('files'));

    $this->consume('files');

    self::assertSame(self::nothing(), $this->kept($deleted, $deletedFile));
    self::assertSame($before, $this->kept($other, $otherFile));
  }

  #[Test]
  #[TestWith(['owner'])]
  #[TestWith(['admin'])]
  #[TestWith(['batch'])]
  public function preservingOnDiskKeepsTheFileAndRemovesTheRest(string $way): void {
    $this->bootParties();
    $id = $this->furnished();
    $file = $this->file($id);
    $this->assertEveryPartIsThere($id, $file);

    $this->remove($way, $id, true);

    self::assertSame(0, $this->queued('files'));
    self::assertSame(self::without(self::nothing(file: true), 'cache'), self::without($this->kept($id, $file), 'cache'));
  }

  #[Test]
  public function theConsumersOfADeletionRemoveTheirRowsWithoutTheDatabaseCascade(): void {
    $this->bootParties();
    $id = $this->furnished();
    $file = $this->file($id);
    $this->assertEveryPartIsThere($id, $file);
    $this->database()->executeStatement('PRAGMA foreign_keys = OFF');

    $this->remove('owner', $id);
    $this->consume('files');

    self::assertSame(self::consumed(self::nothing()), self::consumed($this->kept($id, $file)));
  }

  #[Test]
  public function purgingAUserDeletesAllTheirImages(): void {
    $this->bootParties();
    $first = $this->furnished();
    $second = $this->furnished();
    $files = [$first => $this->file($first), $second => $this->file($second)];

    $this->succeed('DELETE', '/api/user/' . $this->ownerId, $this->adminToken);

    self::assertSame(2, $this->queued('files'));
    $this->consume('files');

    foreach ($files as $id => $file) {
      self::assertSame(self::nothing(), $this->kept($id, $file));
    }
  }

  #[Test]
  public function syncingTheDefaultLicenseUpdatesAllTheOwnersImages(): void {
    $this->bootParties();
    $first = $this->furnished();
    $second = $this->furnished();

    $this->succeed('PATCH', '/api/user/preferences', $this->ownerToken, [
      'license.default' => 'cc-by',
      'license.syncToMedia' => true,
    ]);

    self::assertSame('cc-by', $this->column($first, 'license'));
    self::assertSame('cc-by', $this->column($second, 'license'));
  }
}
