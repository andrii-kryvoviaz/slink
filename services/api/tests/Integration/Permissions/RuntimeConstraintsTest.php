<?php

declare(strict_types=1);

namespace Tests\Integration\Permissions;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\Ticket;
use PHPUnit\Framework\Attributes\TestDox;

#[Group('permissions')]
#[Ticket('209')]
final class RuntimeConstraintsTest extends PermissionTestCase {
  #[Test]
  #[TestDox('The ownership fix changes a symlink itself, not its target, so a planted symlink cannot redirect the recursive chown to a file outside the storage tree')]
  public function ownershipFixDoesNotFollowSymlinkOutsideStorageTree(): void {
    $scenario = $this->bootBareScenario();
    $scenario->buildImageState();

    $outside = $scenario->testRoot() . '/outside_target';
    file_put_contents($outside, "outside\n");
    self::assertSame(0, $scenario->fileOwnerUid($outside), 'the outside file must start root-owned');

    symlink($outside, $scenario->imagesDir() . '/evil_link');

    $scenario->runOwnershipFix();

    self::assertSame(
      0,
      $scenario->fileOwnerUid($outside),
      'the ownership fix must not follow a symlink to chown a file outside the storage tree',
    );
  }

  #[Test]
  #[TestDox('The recursive chown does not follow a symlinked directory, so a root-owned file inside the link target keeps its ownership')]
  public function ownershipFixDoesNotDescendIntoSymlinkedDirectory(): void {
    $scenario = $this->bootBareScenario();
    $scenario->buildImageState();

    $outsideDir = $scenario->testRoot() . '/outside_dir';
    @mkdir($outsideDir, 0o755, true);

    $outsideFile = $outsideDir . '/secret.jpg';
    file_put_contents($outsideFile, "outside\n");
    self::assertSame(0, $scenario->fileOwnerUid($outsideFile), 'the file inside the outside dir must start root-owned');

    symlink($outsideDir, $scenario->imagesDir() . '/evil_dir');

    $scenario->runOwnershipFix();

    self::assertSame(
      0,
      $scenario->fileOwnerUid($outsideFile),
      'the ownership fix must not descend into a symlinked directory to chown files inside it',
    );
  }
}
