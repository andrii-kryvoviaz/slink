<?php

declare(strict_types=1);

namespace Tests\Integration\Http\User;

use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\ValueObject\DisplayName;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;
use Slink\User\Domain\ValueObject\OAuth\OAuthSubject;
use Tests\Integration\Http\Double\StubOAuthAdapter;
use Tests\Integration\Http\HttpTestCase;

final class SsoClaimTest extends HttpTestCase {
  private const string PROVIDER = 'acme';
  private const string EMAIL = 'owner@local.test';
  private const string USERNAME = 'strangeruser';

  protected function setUp(): void {
    parent::setUp();

    StubOAuthAdapter::reset();
    $this->allowRegistration();
    $this->createOAuthProvider(self::PROVIDER);
    StubOAuthAdapter::setIdentity(new OAuthIdentity(
      OAuthSubject::fromPrimitives(self::PROVIDER, 'subject-owner'),
      Email::fromString(self::EMAIL),
      DisplayName::fromString('Owner'),
      true,
    ));
  }

  protected function tearDown(): void {
    parent::tearDown();

    StubOAuthAdapter::reset();
  }

  #[Test]
  public function credentialsOfTheStrangerAreRefusedAfterTheOwnerSignsIn(): void {
    $this->signUpStranger();
    $stranger = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $apiKey = $this->createApiKey($stranger['access_token'])['key'];
    $userId = $this->currentUserId($stranger['access_token']);
    $accessToken = $this->forgeToken($userId, \time() - 1);

    self::assertSame(200, $this->apiRequest('GET', '/api/user', $accessToken));
    self::assertSame(201, $this->externalUpload($apiKey));

    $owner = $this->signInOwner();

    self::assertSame(
      ['password' => 400, 'refresh token' => 400, 'access token' => 401, 'api key' => 401],
      [
        'password' => $this->loginStatus(),
        'refresh token' => $this->refreshStatus($stranger['refresh_token']),
        'access token' => $this->apiRequest('GET', '/api/user', $accessToken),
        'api key' => $this->externalUpload($apiKey),
      ],
    );
    self::assertSame($userId, $this->currentUserId($owner['access_token']));
    $this->assertSessionWorks($owner);
  }

  #[Test]
  public function passwordOfTheStrangerIsRefusedAfterAnAccountAwaitingApprovalIsClaimed(): void {
    $adminToken = $this->bootAdmin();
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD, UserStatus::Inactive);

    self::assertSame(200, $this->ssoSignIn(self::PROVIDER));
    self::assertTrue($this->responsePayload()['approval_required'] ?? false);

    $this->activate($adminToken, $userId);

    self::assertSame(400, $this->loginStatus());
    $this->assertSessionWorks($this->signInOwner());
  }

  #[Test]
  public function anotherSignInOfTheOwnerKeepsTheSessionAndTheApiKey(): void {
    $this->signUpStranger();
    $owner = $this->signInOwner();
    $apiKey = $this->createApiKey($owner['access_token'])['key'];
    \sleep(1);

    $another = $this->signInOwner();

    self::assertSame(201, $this->externalUpload($apiKey));
    $this->assertSessionWorks($owner);
    $this->assertSessionWorks($another);
  }

  #[Test]
  public function ownerSignsInToAnExistingAccountWithLocalAuthDisabled(): void {
    $this->signUpStranger();
    $this->disableLocalAuth();

    $this->assertSessionWorks($this->signInOwner());
    self::assertSame(1, $this->countRowsByColumn('user', 'email', self::EMAIL));
  }

  #[Test]
  public function ownerSignsUpWithLocalAuthDisabled(): void {
    $this->disableLocalAuth();

    $this->assertSessionWorks($this->signInOwner());
    self::assertSame(1, $this->countRowsByColumn('user', 'email', self::EMAIL));
  }

  private function signUpStranger(): void {
    $status = $this->signUp(self::EMAIL, self::USERNAME);

    self::assertContains($status, [200, 201, 204], (string) $this->client->getResponse()->getContent());
  }

  /**
   * @return array{access_token: string, refresh_token: string}
   */
  private function signInOwner(): array {
    $status = $this->ssoSignIn(self::PROVIDER);
    self::assertSame(200, $status, (string) $this->client->getResponse()->getContent());

    /** @var array{access_token: string, refresh_token: string} $payload */
    $payload = $this->responsePayload();

    return $payload;
  }

  /**
   * @param array{access_token: string, refresh_token: string} $session
   */
  private function assertSessionWorks(array $session): void {
    self::assertSame(200, $this->apiRequest('GET', '/api/user', $session['access_token']));
    self::assertSame(200, $this->refreshStatus($session['refresh_token']));
  }

  private function loginStatus(): int {
    return $this->apiRequest(
      'POST',
      '/api/auth/login',
      null,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['username' => self::USERNAME, 'password' => self::PASSWORD], JSON_THROW_ON_ERROR),
    );
  }

  private function currentUserId(string $token): string {
    self::assertSame(200, $this->apiRequest('GET', '/api/user', $token));

    $userId = $this->extractId((string) $this->client->getResponse()->getContent());
    self::assertNotSame('', $userId);

    return $userId;
  }

  private function forgeToken(string $userId, int $issuedAt): string {
    /** @var JWTEncoderInterface $encoder */
    $encoder = static::getContainer()->get('lexik_jwt_authentication.encoder');

    return $encoder->encode([
      'uuid' => $userId,
      'username' => self::USERNAME,
      'roles' => ['ROLE_USER'],
      'iat' => $issuedAt,
      'exp' => $issuedAt + 3600,
    ]);
  }

  private function externalUpload(string $apiKey): int {
    return $this->uploadImageWithFields($apiKey, [], '/api/external/upload');
  }

  private function activate(string $adminToken, string $userId): void {
    $status = $this->apiRequest(
      'PATCH',
      '/api/user/status',
      $adminToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['id' => $userId, 'status' => UserStatus::Active->value], JSON_THROW_ON_ERROR),
    );

    self::assertSame(200, $status, (string) $this->client->getResponse()->getContent());
  }

  private function disableLocalAuth(): void {
    $this->saveSettings('user', [
      'approvalRequired' => false,
      'allowRegistration' => true,
      'localAuthEnabled' => false,
      'password' => [
        'minLength' => 8,
        'requirements' => 0,
      ],
    ]);

    $this->loginStatus();
    self::assertStringContainsStringIgnoringCase(
      'local authentication',
      (string) $this->client->getResponse()->getContent(),
    );
  }

  #[Test]
  #[TestWith([UserStatus::Banned])]
  #[TestWith([UserStatus::Suspended])]
  public function refusedSignInLeavesARestrictedAccountUnchanged(UserStatus $status): void {
    $adminToken = $this->bootAdmin();
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD, $status);

    self::assertSame(400, $this->ssoSignIn(self::PROVIDER));
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));

    $this->activate($adminToken, $userId);

    self::assertSame(200, $this->loginStatus());
  }
}
