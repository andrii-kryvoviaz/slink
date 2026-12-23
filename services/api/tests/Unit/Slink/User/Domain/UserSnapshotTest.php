<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain;

use EventSauce\EventSourcing\Snapshotting\Snapshot;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\User;
use Slink\User\Domain\ValueObject\Auth\HashedPassword;

final class UserSnapshotTest extends TestCase {

  #[Test]
  #[TestWith([UserStatus::Active])]
  #[TestWith([UserStatus::Inactive])]
  public function itKeepsEveryValueThroughSnapshotCycle(UserStatus $status): void {
    $state = [
      'email' => 'john@example.com',
      'username' => 'johndoe',
      'displayName' => 'John Doe',
      'hashedPassword' => HashedPassword::encode('password123')->toString(),
      'status' => $status->value,
      'purged' => true,
      'roles' => ['ROLE_USER', 'ROLE_ADMIN'],
      'linkedOAuthSubjects' => ['acme:subject-1'],
      'preferences' => ['license.default' => 'cc-by'],
    ];

    $user = $this->restore(ID::generate(), $state);

    $this->assertSame($state, $user->createSnapshot()->state());
    $this->assertSame('johndoe', $user->getUsername()->toString());
    $this->assertSame('John Doe', $user->getDisplayName()->toString());
    $this->assertSame($status, $user->getStatus());
    $this->assertTrue($user->isPurged());
  }

  #[Test]
  public function itCanRestoreFromSnapshot(): void {
    $userId = ID::fromString('test-user-id');
    $snapshotData = [
      'email' => 'jane@example.com',
      'username' => 'janedoe',
      'displayName' => 'Jane Doe',
      'hashedPassword' => password_hash('secret123', PASSWORD_BCRYPT),
      'status' => UserStatus::Active->value,
      'roles' => ['ROLE_USER', 'ROLE_MODERATOR']
    ];

    $user = $this->restore($userId, $snapshotData);

    $this->assertEquals('test-user-id', $user->aggregateRootId()->toString());
    $this->assertEquals('janedoe', $user->getUsername()->toString());
    $this->assertEquals('Jane Doe', $user->getDisplayName()->toString());
    $this->assertEquals(UserStatus::Active, $user->getStatus());
    
    $userRoles = $user->getRoles();
    $this->assertContains('ROLE_USER', $userRoles);
    $this->assertContains('ROLE_MODERATOR', $userRoles);
  }

  /**
   * @param array<string, mixed> $state
   */
  private function restore(ID $id, array $state): User {
    /** @var User $user */
    $user = User::reconstituteFromSnapshotAndEvents(new Snapshot($id, 1, $state), $this->noEvents());

    return $user;
  }

  /**
   * @return \Generator<int, object, void, int<0, max>>
   */
  private function noEvents(): \Generator {
    yield from [];

    return 1;
  }
}
