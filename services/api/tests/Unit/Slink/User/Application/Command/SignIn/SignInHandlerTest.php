<?php

declare(strict_types=1);

namespace Unit\Slink\User\Application\Command\SignIn;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\User\Application\Command\SignIn\SignInCommand;
use Slink\User\Application\Command\SignIn\SignInHandler;
use Slink\User\Application\Service\Session;
use Slink\User\Domain\Contracts\AuthProviderInterface;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\RefreshTokenSet;
use Slink\User\Domain\Repository\UserRepositoryInterface;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\User;
use Slink\User\Domain\ValueObject\Auth\HashedPassword;
use Slink\User\Domain\ValueObject\Auth\TokenPair;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\Username;
use Tests\Traits\PrivatePropertyTrait;
use Tests\Traits\TransactionTrait;

#[Group('sc-1186')]
final class SignInHandlerTest extends TestCase {
  use TransactionTrait;

  use PrivatePropertyTrait;

  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itCallsUserSignInMethod(): void {
    $user = $this->createMock(User::class);
    $user->method('getStatus')->willReturn(UserStatus::Active);
    $user->expects($this->once())
      ->method('signIn')
      ->with($this->callback(fn (HashedPassword $verified): bool => $verified->match('password123')));

    $refreshTokenSet = $this->createStub(RefreshTokenSet::class);
    $this->setPrivateProperty($user, 'refreshToken', $refreshTokenSet);

    $tokenPair = $this->createMockTokenPair();

    $userStore = $this->createStub(UserStoreRepositoryInterface::class);
    $userStore->method('getByUsername')->willReturn($user);
    $userStore->method('store');

    $authProvider = $this->createStub(AuthProviderInterface::class);
    $authProvider->method('generateTokenPair')->willReturn($tokenPair);

    $handler = $this->createHandler($userStore, $authProvider);

    $command = new SignInCommand('testuser', 'password123');
    $handler($command);
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itSignsInUserSuccessfullyWithEmail(): void {
    $user = $this->createMockUser();
    $tokenPair = $this->createMockTokenPair();

    $userStore = $this->createMock(UserStoreRepositoryInterface::class);
    $userStore->expects($this->once())
      ->method('getByUsername')
      ->with($this->isInstanceOf(Email::class))
      ->willReturn($user);
    $userStore->expects($this->once())
      ->method('store')
      ->with($user);

    $authProvider = $this->createMock(AuthProviderInterface::class);
    $authProvider->expects($this->once())
      ->method('generateTokenPair')
      ->with($user)
      ->willReturn($tokenPair);

    $handler = $this->createHandler($userStore, $authProvider);

    $command = new SignInCommand('test@example.com', 'password123');
    $result = $handler($command);

    $this->assertSame($tokenPair, $result);
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itSignsInUserSuccessfullyWithUsername(): void {
    $user = $this->createMockUser();
    $tokenPair = $this->createMockTokenPair();

    $userStore = $this->createMock(UserStoreRepositoryInterface::class);
    $userStore->expects($this->once())
      ->method('getByUsername')
      ->with($this->isInstanceOf(Username::class))
      ->willReturn($user);
    $userStore->expects($this->once())
      ->method('store')
      ->with($user);

    $authProvider = $this->createMock(AuthProviderInterface::class);
    $authProvider->expects($this->once())
      ->method('generateTokenPair')
      ->with($user)
      ->willReturn($tokenPair);

    $handler = $this->createHandler($userStore, $authProvider);

    $command = new SignInCommand('testuser', 'password123');
    $result = $handler($command);

    $this->assertSame($tokenPair, $result);
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itThrowsExceptionWhenUserIsBanned(): void {
    $this->expectException(InvalidCredentialsException::class);

    $user = $this->createMockUser(UserStatus::Banned);

    $userStore = $this->createStub(UserStoreRepositoryInterface::class);
    $userStore->method('getByUsername')->willReturn($user);

    $authProvider = $this->createStub(AuthProviderInterface::class);

    $handler = $this->createHandler($userStore, $authProvider);

    $command = new SignInCommand('testuser', 'password123');
    $handler($command);
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itThrowsExceptionWhenUserIsDeleted(): void {
    $this->expectException(InvalidCredentialsException::class);

    $user = $this->createMockUser(UserStatus::Deleted);

    $userStore = $this->createStub(UserStoreRepositoryInterface::class);
    $userStore->method('getByUsername')->willReturn($user);

    $authProvider = $this->createStub(AuthProviderInterface::class);

    $handler = $this->createHandler($userStore, $authProvider);

    $command = new SignInCommand('testuser', 'password123');
    $handler($command);
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itThrowsExceptionWhenUserIsInactive(): void {
    $this->expectException(InvalidCredentialsException::class);

    $user = $this->createMockUser(UserStatus::Inactive);

    $userStore = $this->createStub(UserStoreRepositoryInterface::class);
    $userStore->method('getByUsername')->willReturn($user);

    $authProvider = $this->createStub(AuthProviderInterface::class);

    $handler = $this->createHandler($userStore, $authProvider);

    $command = new SignInCommand('testuser', 'password123');
    $handler($command);
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itThrowsExceptionWhenUserIsSuspended(): void {
    $this->expectException(InvalidCredentialsException::class);

    $user = $this->createMockUser(UserStatus::Suspended);

    $userStore = $this->createStub(UserStoreRepositoryInterface::class);
    $userStore->method('getByUsername')->willReturn($user);

    $authProvider = $this->createStub(AuthProviderInterface::class);

    $handler = $this->createHandler($userStore, $authProvider);

    $command = new SignInCommand('testuser', 'password123');
    $handler($command);
  }

  #[Test]
  public function itThrowsExceptionWhenUserNotFound(): void {
    $this->expectException(InvalidCredentialsException::class);

    $userStore = $this->createStub(UserStoreRepositoryInterface::class);
    $userStore->method('getByUsername')->willReturn(null);

    $authProvider = $this->createStub(AuthProviderInterface::class);

    $handler = $this->createHandler($userStore, $authProvider);

    $command = new SignInCommand('nonexistent', 'password123');
    $handler($command);
  }

  #[Test]
  #[TestWith(['somebody-elses-password'])]
  #[TestWith([null])]
  public function itNeverLoadsTheUserWithoutTheRightPassword(?string $current): void {
    $userStore = $this->createMock(UserStoreRepositoryInterface::class);
    $userStore->expects($this->never())->method('getByUsername');

    $handler = $this->createHandler($userStore, $this->createStub(AuthProviderInterface::class), $current);

    $this->expectException(InvalidCredentialsException::class);
    $handler(new SignInCommand('testuser', 'password123'));
  }

  #[Test]
  public function itRefusesAPasswordThatWasReplacedBeforeTheUserWasLoaded(): void {
    $user = $this->createStub(User::class);
    $user->method('getStatus')->willReturn(UserStatus::Active);
    $user->method('signIn')->willThrowException(new InvalidCredentialsException());

    $userStore = $this->createMock(UserStoreRepositoryInterface::class);
    $userStore->expects($this->once())->method('getByUsername')->willReturn($user);
    $userStore->expects($this->never())->method('store');

    $authProvider = $this->createMock(AuthProviderInterface::class);
    $authProvider->expects($this->never())->method('generateTokenPair');

    $handler = $this->createHandler($userStore, $authProvider);

    $this->expectException(InvalidCredentialsException::class);
    $handler(new SignInCommand('testuser', 'password123'));
  }

  private function createHandler(
    UserStoreRepositoryInterface $userStore,
    AuthProviderInterface $authProvider,
    ?string $password = 'password123',
  ): SignInHandler {
    $userRepository = $this->createStub(UserRepositoryInterface::class);
    $userRepository->method('findPassword')->willReturn($password === null ? null : HashedPassword::encode($password));

    return new SignInHandler($userRepository, $userStore, new Session($userStore, $authProvider, $this->entityManager()));
  }

  private function createMockTokenPair(): TokenPair {
    $tokenPair = $this->createStub(TokenPair::class);
    $futureTimestamp = time() + 3600;
    $tokenPair->method('getRefreshToken')->willReturn('550e8400-e29b-41d4-a716-446655440000.' . $futureTimestamp);
    $tokenPair->method('getAccessToken')->willReturn('eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9');
    return $tokenPair;
  }

  private function createMockUser(UserStatus $status = UserStatus::Active): mixed {
    $user = $this->createStub(User::class);
    $user->method('getStatus')->willReturn($status);

    $refreshTokenSet = $this->createStub(RefreshTokenSet::class);
    $this->setPrivateProperty($user, 'refreshToken', $refreshTokenSet);

    return $user;
  }
}
