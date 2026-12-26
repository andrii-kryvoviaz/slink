<?php

declare(strict_types=1);

namespace Tests\Integration\Http\User;

use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Authenticator\Token\JWTPostAuthenticationToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\User\Application\Command\CreateApiKey\CreateApiKeyCommand;
use Slink\User\Application\Command\ResetPassword\ResetPasswordCommand;
use Slink\User\Domain\Enum\UserRole;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\CacheClearer\CacheClearerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Tests\Integration\Http\HttpTestCase;

final class TokenRevocationTest extends HttpTestCase {
  private const string NEW_PASSWORD = 'NewPassword456!';

  private function changeStatus(string $adminToken, string $userId, UserStatus $status): void {
    $responseStatus = $this->apiRequest(
      'PATCH',
      '/api/user/status',
      $adminToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['id' => $userId, 'status' => $status->value], JSON_THROW_ON_ERROR),
    );

    self::assertSame(
      200,
      $responseStatus,
      'Status change failed: ' . (string) $this->client->getResponse()->getContent(),
    );
  }

  private function changeRole(string $method, string $adminToken, string $userId, UserRole $role = UserRole::Admin): void {
    $status = $this->apiRequest(
      $method,
      '/api/user/role',
      $adminToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['id' => $userId, 'role' => $role->value], JSON_THROW_ON_ERROR),
    );

    self::assertContains($status, [200, 204], (string) $this->client->getResponse()->getContent());
  }

  private function purge(string $adminToken, string $userId): void {
    $status = $this->apiRequest('DELETE', '/api/user/' . $userId, $adminToken);

    self::assertSame(204, $status, 'Purge failed: ' . (string) $this->client->getResponse()->getContent());
  }

  /**
   * @param array<string, mixed> $claims
   */
  private function forgeToken(string $userId, array $claims = []): string {
    /** @var JWTEncoderInterface $encoder */
    $encoder = static::getContainer()->get('lexik_jwt_authentication.encoder');

    return $encoder->encode([
      'uuid' => $userId,
      'username' => 'memberuser',
      'roles' => ['ROLE_USER'],
      'iat' => \time(),
      'exp' => \time() + 3600,
      ...$claims,
    ]);
  }

  private function forgeCurrentToken(string $userId): string {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $version = $entityManager->getConnection()->fetchOne(
      'SELECT token_version FROM "user" WHERE uuid = :uuid',
      ['uuid' => $userId],
    );

    return $this->forgeToken($userId, ['token_version' => $version]);
  }

  /**
   * @return array{access_token: string, refresh_token: string}
   */
  private function changePassword(): array {
    $status = $this->apiRequest(
      'POST',
      '/api/user/change-password',
      $this->login('memberuser', self::PASSWORD),
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode([
        'old_password' => self::PASSWORD,
        'password' => self::NEW_PASSWORD,
        'confirm' => self::NEW_PASSWORD,
      ], JSON_THROW_ON_ERROR),
    );

    $content = (string) $this->client->getResponse()->getContent();
    self::assertSame(200, $status, 'Password change failed: ' . $content);

    /** @var array{access_token: string, refresh_token: string} $payload */
    $payload = \json_decode($content, true, 512, JSON_THROW_ON_ERROR);

    return $payload;
  }

  private function issuedToken(): string {
    $token = $this->responsePayload()['access_token'] ?? null;
    self::assertIsString($token);

    return $token;
  }

  private function resetPassword(): void {
    $this->commandBus()->handleSync(new ResetPasswordCommand('member@local.test', self::NEW_PASSWORD));
  }

  private function clearCachePools(): void {
    /** @var CacheClearerInterface $clearer */
    $clearer = static::getContainer()->get('cache.global_clearer');
    $clearer->clear('');
  }

  private function countApiKeys(string $userId): int {
    return $this->countRowsByColumn('api_key', 'user_id', $userId);
  }

  /**
   * @param non-empty-string $userId
   */
  private function createApiKeyWith(string $token, string $userId): void {
    /** @var TokenStorageInterface $storage */
    $storage = static::getContainer()->get(TokenStorageInterface::class);
    $user = JwtUser::createFromPayload($userId, ['roles' => ['ROLE_USER']]);
    $storage->setToken(new JWTPostAuthenticationToken($user, 'api', $user->getRoles(), $token));

    $this->commandBus()->handleSync(new CreateApiKeyCommand('integration-key')->withContext(['userId' => $userId]));
  }

  #[Test]
  public function tokenIssuedInTheSameSecondAsAPurgeIsRejected(): void {
    $adminToken = $this->bootAdmin();
    $memberId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $memberToken = $this->login('memberuser', self::PASSWORD);

    $this->purge($adminToken, $memberId);

    self::assertSame(401, $this->apiRequest('GET', '/api/user', $memberToken));
  }

  #[Test]
  public function tokenIssuedAfterAPurgeIsRejected(): void {
    $adminToken = $this->bootAdmin();
    $memberId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);

    $this->purge($adminToken, $memberId);

    self::assertSame(401, $this->apiRequest('GET', '/api/user', $this->forgeCurrentToken($memberId)));
  }

  #[Test]
  public function tokenIssuedAfterASoftDeleteIsRejected(): void {
    $adminToken = $this->bootAdmin();
    $memberId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);

    $this->changeStatus($adminToken, $memberId, UserStatus::Deleted);

    self::assertSame(401, $this->apiRequest('GET', '/api/user', $this->forgeCurrentToken($memberId)));
  }

  /**
   * @return iterable<string, array{\Closure(self, string, string): void}>
   */
  public static function cancellationProvider(): iterable {
    yield 'password changed by the owner' => [static function (self $test): void {
      $test->changePassword();
    }];
    yield 'password reset' => [static fn (self $test) => $test->resetPassword()];
    yield 'role granted' => [
      static fn (self $test, string $adminToken, string $memberId) => $test->changeRole('POST', $adminToken, $memberId),
    ];
    yield 'role granted and revoked' => [static function (self $test, string $adminToken, string $memberId): void {
      $test->changeRole('POST', $adminToken, $memberId);
      $test->changeRole('DELETE', $adminToken, $memberId);
    }];

    foreach ([UserStatus::Banned, UserStatus::Suspended, UserStatus::Inactive, UserStatus::Deleted] as $status) {
      yield $status->value => [
        static fn (self $test, string $adminToken, string $memberId) => $test->changeStatus($adminToken, $memberId, $status),
      ];
    }

    yield 'banned and reactivated' => [static function (self $test, string $adminToken, string $memberId): void {
      $test->changeStatus($adminToken, $memberId, UserStatus::Banned);
      $test->changeStatus($adminToken, $memberId, UserStatus::Active);
    }];
  }

  /**
   * @param \Closure(self, string, string): void $cancel
   */
  #[Test]
  #[DataProvider('cancellationProvider')]
  public function tokenIssuedInTheSameSecondAsItsCancellationIsRejected(\Closure $cancel): void {
    $adminToken = $this->bootAdmin();
    $memberId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $memberToken = $this->login('memberuser', self::PASSWORD);

    self::assertSame(200, $this->apiRequest('GET', '/api/user', $memberToken));

    $cancel($this, $adminToken, $memberId);

    self::assertSame(401, $this->apiRequest('GET', '/api/user', $memberToken));

    $this->clearCachePools();

    self::assertSame(401, $this->apiRequest('GET', '/api/user', $memberToken));
  }

  #[Test]
  public function refreshAfterARoleChangeGivesAWorkingToken(): void {
    $adminToken = $this->bootAdmin();
    $memberId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $session = $this->authenticateWithRefreshToken('memberuser', self::PASSWORD);

    $this->changeRole('POST', $adminToken, $memberId);

    self::assertSame(401, $this->apiRequest('GET', '/api/users/1', $session['access_token']));
    self::assertSame(200, $this->refreshStatus($session['refresh_token']));
    self::assertSame(200, $this->apiRequest('GET', '/api/users/1', $this->issuedToken()));
  }

  /**
   * @param array<string, mixed> $claims
   */
  #[Test]
  #[TestWith([[]])]
  #[TestWith([['token_version' => null]])]
  #[TestWith([['token_version' => '0']])]
  public function tokenWithoutAValidVersionIsRejectedAndTheRefreshTokenStillWorks(array $claims): void {
    $memberId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $session = $this->authenticateWithRefreshToken('memberuser', self::PASSWORD);

    self::assertSame(401, $this->apiRequest('GET', '/api/user', $this->forgeToken($memberId, $claims)));
    self::assertSame(200, $this->refreshStatus($session['refresh_token']));
    self::assertSame(200, $this->apiRequest('GET', '/api/user', $this->issuedToken()));
  }

  #[Test]
  public function apiKeyIsNotCreatedOnceTheTokenOfTheRequestIsCancelled(): void {
    /** @var non-empty-string $memberId */
    $memberId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $memberToken = $this->login('memberuser', self::PASSWORD);

    $this->createApiKeyWith($memberToken, $memberId);
    self::assertSame(1, $this->countApiKeys($memberId));

    $this->resetPassword();

    try {
      $this->createApiKeyWith($memberToken, $memberId);
      self::fail('A cancelled token created an API key');
    } catch (InvalidCredentialsException) {
      self::assertSame(0, $this->countApiKeys($memberId));
    }
  }

  #[Test]
  public function tokenIssuedAfterARestrictionIsLiftedIsAccepted(): void {
    $adminToken = $this->bootAdmin();
    $memberId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);

    $this->changeStatus($adminToken, $memberId, UserStatus::Banned);
    $this->changeStatus($adminToken, $memberId, UserStatus::Active);

    self::assertSame(200, $this->apiRequest('GET', '/api/user', $this->login('memberuser', self::PASSWORD)));
  }

  #[Test]
  public function deletedUserTokenIsRejectedAfterTheCachePoolsAreCleared(): void {
    $adminToken = $this->bootAdmin();
    $memberId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $memberToken = $this->login('memberuser', self::PASSWORD);

    $this->changeStatus($adminToken, $memberId, UserStatus::Deleted);
    $this->clearCachePools();

    self::assertSame(401, $this->apiRequest('GET', '/api/user', $memberToken));
  }

  #[Test]
  public function activeUserTokenSurvivesClearedCachePools(): void {
    $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $memberToken = $this->login('memberuser', self::PASSWORD);

    $this->clearCachePools();

    self::assertSame(200, $this->apiRequest('GET', '/api/user', $memberToken));
  }

  #[Test]
  public function adminTokenSurvivesClearedCachePools(): void {
    $adminToken = $this->bootAdmin();

    $this->clearCachePools();

    self::assertSame(200, $this->apiRequest('GET', '/api/users/1', $adminToken));
  }

  /**
   * @return iterable<string, array{\Closure(self): void}>
   */
  public static function passwordReplacementProvider(): iterable {
    yield 'changed by the owner' => [static function (self $test): void {
      $test->changePassword();
    }];
    yield 'reset without the old password' => [static fn (self $test) => $test->resetPassword()];
  }

  /**
   * @param \Closure(self): void $replacePassword
   */
  #[Test]
  #[DataProvider('passwordReplacementProvider')]
  public function refreshTokensOfEveryLoginAreRejectedAfterThePasswordIsReplaced(\Closure $replacePassword): void {
    $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $first = $this->authenticateWithRefreshToken('memberuser', self::PASSWORD);
    $second = $this->authenticateWithRefreshToken('memberuser', self::PASSWORD);

    $replacePassword($this);

    self::assertSame(
      [400, 400],
      [$this->refreshStatus($first['refresh_token']), $this->refreshStatus($second['refresh_token'])],
    );
  }

  /**
   * @param \Closure(self): void $replacePassword
   */
  #[Test]
  #[DataProvider('passwordReplacementProvider')]
  public function signingInWithTheNewPasswordStartsAWorkingSession(\Closure $replacePassword): void {
    $this->createUser('member@local.test', 'memberuser', self::PASSWORD);

    $replacePassword($this);

    $session = $this->authenticateWithRefreshToken('memberuser', self::NEW_PASSWORD);

    self::assertSame(200, $this->apiRequest('GET', '/api/user', $session['access_token']));
    self::assertSame(200, $this->refreshStatus($session['refresh_token']));
  }

  #[Test]
  public function tokensReturnedByAPasswordChangeStartTheOnlyWorkingSession(): void {
    $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $previous = $this->authenticateWithRefreshToken('memberuser', self::PASSWORD);

    $session = $this->changePassword();

    self::assertSame(200, $this->apiRequest('GET', '/api/user', $session['access_token']));
    self::assertSame(200, $this->refreshStatus($session['refresh_token']));
    self::assertSame(401, $this->apiRequest('GET', '/api/user', $previous['access_token']));
    self::assertSame(400, $this->refreshStatus($previous['refresh_token']));
  }

  #[Test]
  public function revokingTheImplicitUserRoleTwiceLeavesIssuedTokensValid(): void {
    $adminToken = $this->bootAdmin();
    $memberId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $memberToken = $this->login('memberuser', self::PASSWORD);

    self::assertSame(200, $this->apiRequest('GET', '/api/user', $memberToken));

    $this->changeRole('DELETE', $adminToken, $memberId, UserRole::User);
    $this->changeRole('DELETE', $adminToken, $memberId, UserRole::User);

    self::assertSame(200, $this->apiRequest('GET', '/api/user', $memberToken));
  }
}
