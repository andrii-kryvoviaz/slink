<?php

declare(strict_types=1);

namespace Unit\Slink\User\Infrastructure\ReadModel\Projection;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\Event\Role\UserGrantedRole;
use Slink\User\Domain\Event\Role\UserRevokedRole;
use Slink\User\Domain\Event\UserPasswordWasChanged;
use Slink\User\Domain\Event\UserPasswordWasReset;
use Slink\User\Domain\Event\UserStatusWasChanged;
use Slink\User\Domain\Event\UserWasPurged;
use Slink\User\Domain\Repository\ApiKeyRepositoryInterface;
use Slink\User\Domain\Repository\OAuthLinkRepositoryInterface;
use Slink\User\Domain\Repository\RefreshTokenRepositoryInterface;
use Slink\User\Domain\Repository\UserPreferencesRepositoryInterface;
use Slink\User\Domain\Repository\UserRepositoryInterface;
use Slink\User\Domain\ValueObject\Auth\HashedPassword;
use Slink\User\Domain\ValueObject\DisplayName;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\Role;
use Slink\User\Domain\ValueObject\Username;
use Slink\User\Infrastructure\ReadModel\Projection\UserProjection;
use Slink\User\Infrastructure\ReadModel\View\UserRoleView;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Tests\Traits\PrivatePropertyTrait;

final class UserProjectionTest extends TestCase {
  use PrivatePropertyTrait;

  private UserRepositoryInterface&MockObject $repository;
  private UserPreferencesRepositoryInterface&MockObject $preferencesRepository;
  private RefreshTokenRepositoryInterface&MockObject $refreshTokenRepository;
  private ApiKeyRepositoryInterface&MockObject $apiKeyRepository;
  private OAuthLinkRepositoryInterface&MockObject $oauthLinkRepository;

  protected function setUp(): void {
    $this->repository = $this->createMock(UserRepositoryInterface::class);
    $this->preferencesRepository = $this->createMock(UserPreferencesRepositoryInterface::class);
    $this->refreshTokenRepository = $this->createMock(RefreshTokenRepositoryInterface::class);
    $this->apiKeyRepository = $this->createMock(ApiKeyRepositoryInterface::class);
    $this->oauthLinkRepository = $this->createMock(OAuthLinkRepositoryInterface::class);
  }

  #[Test]
  public function itRevokesAccessOnDeletedStatus(): void {
    $id = ID::generate();
    $userId = $id->toString();

    $user = $this->createMock(UserView::class);
    $user->expects($this->once())->method('setStatus')->with(UserStatus::Deleted);
    $user->expects($this->once())->method('clearRoles');
    $user->expects($this->once())->method('revokeIdentity');

    $this->repository->expects($this->once())->method('one')->with($id)->willReturn($user);
    $this->repository->expects($this->once())->method('save')->with($user);

    $this->refreshTokenRepository->expects($this->once())->method('deleteByUserId')->with($userId);
    $this->apiKeyRepository->expects($this->once())->method('deleteByUserId')->with($id);
    $this->oauthLinkRepository->expects($this->once())->method('deleteByUserId')->with($userId);
    $this->preferencesRepository->expects($this->never())->method('deleteByUserId');

    $this->createProjection()->handleUserStatusWasChanged(new UserStatusWasChanged($id, UserStatus::Deleted));
  }

  #[Test]
  public function itCancelsTokensButKeepsAccessWhenTheStatusChanges(): void {
    $id = ID::generate();

    $user = $this->expectNewVersions($id, 1);

    $this->refreshTokenRepository->expects($this->never())->method('deleteByUserId');
    $this->apiKeyRepository->expects($this->never())->method('deleteByUserId');
    $this->oauthLinkRepository->expects($this->never())->method('deleteByUserId');
    $this->preferencesRepository->expects($this->never())->method('deleteByUserId');

    $this->createProjection()->handleUserStatusWasChanged(new UserStatusWasChanged($id, UserStatus::Suspended));

    self::assertSame(UserStatus::Suspended->value, $user->getStatus());
    $this->assertAccessKept($user);
  }

  #[Test]
  public function itCancelsTokensOnEveryRoleChange(): void {
    $id = ID::generate();
    $user = $this->expectNewVersions($id, 2);

    $this->refreshTokenRepository->expects($this->never())->method('deleteByUserId');
    $this->apiKeyRepository->expects($this->never())->method('deleteByUserId');
    $this->oauthLinkRepository->expects($this->never())->method('deleteByUserId');
    $this->preferencesRepository->expects($this->never())->method('deleteByUserId');

    $entityManager = $this->createStub(EntityManagerInterface::class);
    $entityManager->method('getReference')->willReturn(new UserRoleView('ROLE_ADMIN', 'Admin'));
    $projection = $this->createProjection($entityManager);

    $projection->handleUserGrantedRole(new UserGrantedRole($id, Role::fromString('ROLE_ADMIN')));
    self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $user->getRoles());

    $projection->handleUserRevokedRole(new UserRevokedRole($id, Role::fromString('ROLE_ADMIN')));
    $this->assertAccessKept($user);
  }

  #[Test]
  public function itRevokesAccessAndDeletesPreferencesOnUserPurged(): void {
    $id = ID::generate();
    $userId = $id->toString();

    $user = $this->createMock(UserView::class);
    $user->expects($this->never())->method('setStatus');
    $user->expects($this->once())->method('clearRoles');
    $user->expects($this->once())->method('revokeIdentity');

    $this->repository->expects($this->once())->method('one')->with($id)->willReturn($user);
    $this->repository->expects($this->once())->method('save')->with($user);

    $this->refreshTokenRepository->expects($this->once())->method('deleteByUserId')->with($userId);
    $this->apiKeyRepository->expects($this->once())->method('deleteByUserId')->with($id);
    $this->oauthLinkRepository->expects($this->once())->method('deleteByUserId')->with($userId);

    $this->preferencesRepository->expects($this->once())
      ->method('deleteByUserId')
      ->with($userId);

    $this->createProjection()->handleUserWasPurged(new UserWasPurged($id));
  }

  #[Test]
  public function itRevokesAccessIdempotentlyAcrossStatusChangeAndRepeatedPurge(): void {
    $id = ID::generate();
    $userId = $id->toString();
    $user = $this->createRealUser($id);

    $this->repository->expects($this->exactly(3))->method('one')->with($id)->willReturn($user);
    $this->repository->expects($this->exactly(3))->method('save')->with($user);
    $this->preferencesRepository->expects($this->exactly(2))->method('deleteByUserId')->with($userId);
    $this->refreshTokenRepository->expects($this->exactly(3))->method('deleteByUserId')->with($userId);
    $this->apiKeyRepository->expects($this->exactly(3))->method('deleteByUserId')->with($id);
    $this->oauthLinkRepository->expects($this->exactly(3))->method('deleteByUserId')->with($userId);

    $projection = $this->createProjection();

    $projection->handleUserStatusWasChanged(new UserStatusWasChanged($id, UserStatus::Deleted));
    $projection->handleUserWasPurged(new UserWasPurged($id));
    $projection->handleUserWasPurged(new UserWasPurged($id));

    self::assertNull($user->getEmail());
    self::assertNull($user->getUsername());
    self::assertSame('Member', $user->getDisplayName());
    self::assertSame([], $user->getRoles());
  }

  #[Test]
  public function itEndsSessionsAndKeepsApiKeysOnPasswordChanged(): void {
    $id = ID::generate();
    $password = HashedPassword::encode('newPassword123');
    $user = $this->expectEndedSessions($id);
    $this->apiKeyRepository->expects($this->never())->method('deleteByUserId');

    $this->createProjection()->handleUserPasswordWasChanged(new UserPasswordWasChanged($id, $password));

    self::assertSame($password, $user->getPassword());
    $this->assertAccessKept($user);
  }

  #[Test]
  public function itEndsSessionsAndDeletesApiKeysOnPasswordReset(): void {
    $id = ID::generate();
    $password = HashedPassword::encode('newPassword123');
    $user = $this->expectEndedSessions($id);
    $this->apiKeyRepository->expects($this->once())->method('deleteByUserId')->with($id);

    $this->createProjection()->handleUserPasswordWasReset(new UserPasswordWasReset($id, $password));

    self::assertSame($password, $user->getPassword());
    $this->assertAccessKept($user);
  }

  private function expectEndedSessions(ID $id): UserView {
    $this->refreshTokenRepository->expects($this->once())->method('deleteByUserId')->with($id->toString());
    $this->oauthLinkRepository->expects($this->never())->method('deleteByUserId');
    $this->preferencesRepository->expects($this->never())->method('deleteByUserId');

    return $this->expectNewVersions($id, 1);
  }

  private function expectNewVersions(ID $id, int $saves): UserView {
    $user = $this->createRealUser($id);
    $versions = [$this->getPrivateProperty($user, 'tokenVersion')];

    $this->repository->expects($this->exactly($saves))->method('one')->with($id)->willReturn($user);
    $this->repository->expects($this->exactly($saves))
      ->method('save')
      ->with($this->callback(function (UserView $saved) use ($user, &$versions): bool {
        self::assertSame($user, $saved);
        $version = $this->getPrivateProperty($saved, 'tokenVersion');
        self::assertNotContains($version, $versions);
        $versions[] = $version;

        return true;
      }));

    return $user;
  }

  private function assertAccessKept(UserView $user): void {
    self::assertSame('member@example.com', $user->getEmail());
    self::assertSame('member', $user->getUsername());
    self::assertSame(['ROLE_USER'], $user->getRoles());
  }

  private function createRealUser(ID $id): UserView {
    $role = new UserRoleView('ROLE_USER', 'User');

    return new UserView(
      $id->toString(),
      Email::fromString('member@example.com'),
      Username::fromString('member'),
      DisplayName::fromString('Member'),
      HashedPassword::encode('password123'),
      DateTime::now(),
      null,
      UserStatus::Active,
      new ArrayCollection([$role]),
    );
  }

  private function createProjection(?EntityManagerInterface $entityManager = null): UserProjection {
    return new UserProjection(
      $this->repository,
      $entityManager ?? $this->createStub(EntityManagerInterface::class),
      $this->preferencesRepository,
      $this->refreshTokenRepository,
      $this->apiKeyRepository,
      $this->oauthLinkRepository,
    );
  }
}
