<?php

declare(strict_types=1);

namespace Tests\Integration\Http\User;

use Doctrine\ORM\EntityManagerInterface;
use EventSauce\EventSourcing\DotSeparatedSnakeCaseInflector;
use EventSauce\EventSourcing\Serialization\SerializablePayload;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\DataMigration\DataMigrationRunner;
use Slink\Shared\Infrastructure\Persistence\Doctrine\DataMigrations\Migration20261224191829;
use Slink\User\Application\Command\DeleteOAuthProvider\DeleteOAuthProviderCommand;
use Slink\User\Application\Command\PurgeUser\PurgeUserCommand;
use Slink\User\Application\Command\ResetPassword\ResetPasswordCommand;
use Slink\User\Application\Command\UpdateOAuthProvider\UpdateOAuthProviderCommand;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\Factory\UserFactory;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\ValueObject\Auth\Credentials;
use Slink\User\Domain\ValueObject\Auth\HashedPassword;
use Slink\User\Domain\ValueObject\DisplayName;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;
use Slink\User\Domain\ValueObject\OAuth\OAuthSubject;
use Slink\User\Domain\ValueObject\Username;
use Tests\Integration\Console\Boot\SeedsLegacyEventStore;
use Tests\Integration\Http\Double\StubOAuthAdapter;
use Tests\Integration\Http\HttpTestCase;

final class SsoClaimTest extends HttpTestCase {
  use SeedsLegacyEventStore;

  private const string PROVIDER = 'acme';
  private const string OTHER_PROVIDER = 'globex';
  private const string SUBJECT = 'subject-owner';
  private const string EMAIL = 'owner@local.test';
  private const string USERNAME = 'strangeruser';
  private const string WRONG_PASSWORD = 'WrongPassword1!';
  private const string NEW_PASSWORD = 'NewPassword2!';
  private const string RESTART = 'Sign-in could not be completed. Please start again.';

  private string $providerId;

  protected function setUp(): void {
    parent::setUp();

    StubOAuthAdapter::reset();
    $this->allowRegistration();
    $this->providerId = $this->createOAuthProvider(self::PROVIDER);
    $this->identify(self::PROVIDER);
  }

  protected function tearDown(): void {
    $this->removeLegacyStore();

    parent::tearDown();

    StubOAuthAdapter::reset();
  }

  #[Test]
  public function ownerWithoutThePasswordOfTheStrangerLinksNothing(): void {
    $this->signUpStranger();
    $stranger = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $apiKey = $this->createApiKey($stranger['access_token'])['key'];
    $userId = $this->currentUserId($stranger['access_token']);

    self::assertSame(400, $this->ssoLink(['token' => $this->startLink(), 'password' => self::WRONG_PASSWORD]));

    self::assertSame(['password'], $this->violatedProperties());
    $this->assertUntouched($userId, $stranger, $apiKey);
    self::assertSame(200, $this->refreshStatus($stranger['refresh_token']));
  }

  #[Test]
  public function ownerLinksWithTheNewPasswordAfterAPasswordReset(): void {
    $this->signUpStranger();
    $stranger = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $apiKey = $this->createApiKey($stranger['access_token'])['key'];
    $userId = $this->currentUserId($stranger['access_token']);
    $this->commandBus()->handle(new ResetPasswordCommand(self::EMAIL, self::NEW_PASSWORD));

    self::assertSame(200, $this->ssoLink(['token' => $this->startLink(), 'password' => self::NEW_PASSWORD]));
    $owner = $this->tokens();

    self::assertSame(
      ['password' => 400, 'refresh token' => 400, 'access token' => 401, 'api key' => 401],
      [
        'password' => $this->loginStatus(),
        'refresh token' => $this->refreshStatus($stranger['refresh_token']),
        'access token' => $this->apiRequest('GET', '/api/user', $stranger['access_token']),
        'api key' => $this->externalUpload($apiKey),
      ],
    );
    self::assertSame($userId, $this->currentUserId($owner['access_token']));
    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    $this->assertSessionWorks($owner);
  }

  #[Test]
  public function anotherSignInOfTheOwnerKeepsTheSessionAndTheApiKey(): void {
    $this->signUpStranger();
    self::assertSame(200, $this->ssoLink(['token' => $this->startLink(), 'password' => self::PASSWORD]));
    $owner = $this->tokens();
    $apiKey = $this->createApiKey($owner['access_token'])['key'];

    $another = $this->signInOwner();

    self::assertSame(201, $this->externalUpload($apiKey));
    $this->assertSessionWorks($owner);
    $this->assertSessionWorks($another);
  }

  #[Test]
  public function ownerSignsInToAnExistingAccountWithLocalAuthDisabled(): void {
    $this->signUpStranger();
    $stranger = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $apiKey = $this->createApiKey($stranger['access_token'])['key'];
    $userId = $this->currentUserId($stranger['access_token']);
    $this->disableLocalAuth();
    $hash = $this->passwordHash($userId);

    $token = $this->startLink();

    self::assertSame(self::EMAIL, $this->responsePayload()['email'] ?? null);
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    self::assertSame($hash, $this->passwordHash($userId));
    self::assertSame(200, $this->apiRequest('GET', '/api/user', $stranger['access_token']));

    self::assertSame(400, $this->ssoLink(['token' => $token, 'password' => self::WRONG_PASSWORD]));
    self::assertSame(['password'], $this->violatedProperties());
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));

    self::assertSame(200, $this->ssoLink(['token' => $token, 'password' => self::PASSWORD]));
    $owner = $this->tokens();

    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    self::assertSame(1, $this->countRowsByColumn('user', 'email', self::EMAIL));
    self::assertSame($hash, $this->passwordHash($userId));
    self::assertSame(201, $this->externalUpload($apiKey));
    $this->assertSessionWorks($stranger);
    $this->assertSessionWorks($owner);
  }

  #[Test]
  public function ownerSignsUpWithLocalAuthDisabled(): void {
    $this->disableLocalAuth();

    $this->assertSessionWorks($this->signInOwner());
    self::assertSame(1, $this->countRowsByColumn('user', 'email', self::EMAIL));
  }

  #[Test]
  public function firstSignInWithSsoChangesNothingUntilItIsConfirmed(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $session = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $apiKey = $this->createApiKey($session['access_token'])['key'];

    self::assertSame(200, $this->ssoSignIn(self::PROVIDER));

    self::assertSame(['link_required', 'token', 'email'], \array_keys($this->responsePayload()));
    self::assertSame(self::EMAIL, $this->responsePayload()['email']);
    $this->assertUntouched($userId, $session, $apiKey);
  }

  #[Test]
  public function currentPasswordLinksTheAccountAndKeepsItsCredentials(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $session = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $apiKey = $this->createApiKey($session['access_token'])['key'];

    self::assertSame(200, $this->ssoLink(['token' => $this->startLink(), 'password' => self::PASSWORD]));
    $linked = $this->tokens();

    self::assertSame($userId, $this->currentUserId($linked['access_token']));
    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    self::assertSame(
      ['password' => 200, 'access token' => 200, 'refresh token' => 200, 'api key' => 201],
      [
        'password' => $this->loginStatus(),
        'access token' => $this->apiRequest('GET', '/api/user', $session['access_token']),
        'refresh token' => $this->refreshStatus($session['refresh_token']),
        'api key' => $this->externalUpload($apiKey),
      ],
    );
    $this->assertSessionWorks($linked);
    $this->assertSessionWorks($this->signInOwner());
  }

  #[Test]
  public function wrongPasswordChangesNothingAndCanBeCorrected(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $session = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $apiKey = $this->createApiKey($session['access_token'])['key'];
    $token = $this->startLink();

    self::assertSame(400, $this->ssoLink(['token' => $token, 'password' => self::WRONG_PASSWORD]));

    self::assertSame(['password'], $this->violatedProperties());
    self::assertStringNotContainsString($token, (string) $this->client->getResponse()->getContent());
    $this->assertUntouched($userId, $session, $apiKey);
    self::assertSame(200, $this->ssoLink(['token' => $token, 'password' => self::PASSWORD]));
  }

  #[Test]
  public function rightPasswordIsRefusedAfterFiveWrongOnes(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $token = $this->startLink();

    for ($attempt = 1; $attempt <= 4; $attempt++) {
      self::assertSame(400, $this->ssoLink(['token' => $token, 'password' => self::WRONG_PASSWORD]));
      self::assertSame(['password'], $this->violatedProperties());
    }

    $this->assertLinkRefused(['token' => $token, 'password' => self::WRONG_PASSWORD]);
    $this->assertLinkRefused(['token' => $token, 'password' => self::PASSWORD]);
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    self::assertSame(200, $this->loginStatus());
  }

  #[Test]
  public function fifthAttemptWithTheRightPasswordLinksTheAccount(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $token = $this->startLink();

    for ($attempt = 1; $attempt <= 4; $attempt++) {
      self::assertSame(400, $this->ssoLink(['token' => $token, 'password' => self::WRONG_PASSWORD]));
    }

    self::assertSame(200, $this->ssoLink(['token' => $token, 'password' => self::PASSWORD]));
    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
  }

  /**
   * @param array<string, mixed> $body
   * @param list<string> $violations
   */
  #[Test]
  #[TestWith([[], ['token', 'password']])]
  #[TestWith([['password' => ''], ['password']])]
  public function requestWithoutAPasswordIsInvalidAndChangesNothing(array $body, array $violations): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $token = $this->startLink();

    self::assertSame(422, $this->ssoLink(['token' => $token, ...$body]));

    self::assertSame($violations, $this->violatedProperties());
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    self::assertSame(200, $this->loginStatus());
  }

  #[Test]
  public function resetRequestWithoutAPasswordIsInvalidAndLinksNothing(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $token = $this->startLink();

    self::assertSame(422, $this->ssoLink(['token' => $token, 'reset' => true]));

    self::assertSame(['token', 'password'], $this->violatedProperties());
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    self::assertSame(200, $this->loginStatus());
  }

  #[Test]
  public function linkTokenWorksOnce(): void {
    $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $token = $this->startLink();
    self::assertSame(200, $this->ssoLink(['token' => $token, 'password' => self::PASSWORD]));

    $this->assertLinkRefused(['token' => $token, 'password' => self::PASSWORD]);
    self::assertSame(200, $this->loginStatus());
  }

  #[Test]
  public function linkTokenExpires(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $token = $this->startLink();
    self::mockTime('+301 seconds');

    $this->assertLinkRefused(['token' => $token, 'password' => self::PASSWORD]);
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
  }

  #[Test]
  public function unknownLinkTokenIsRefused(): void {
    $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);

    $this->assertLinkRefused(['token' => \bin2hex(\random_bytes(32)), 'password' => self::PASSWORD]);
    self::assertSame(200, $this->loginStatus());
  }

  #[Test]
  public function secondPendingLinkOfTheSameIdentityIsRefusedOnceItIsLinked(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $first = $this->startLink();
    $second = $this->startLink();
    self::assertSame(200, $this->ssoLink(['token' => $first, 'password' => self::PASSWORD]));

    $this->assertLinkRefused(['token' => $second, 'password' => self::PASSWORD]);
    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    self::assertSame(200, $this->loginStatus());
  }

  #[Test]
  public function pendingLinkOfAnotherIdentityIsFinishedWithThePasswordAfterTheFirst(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $first = $this->startLink();
    $this->createOAuthProvider(self::OTHER_PROVIDER);
    $this->identify(self::OTHER_PROVIDER);
    $second = $this->startLink(self::OTHER_PROVIDER);
    self::assertSame(200, $this->ssoLink(['token' => $first, 'password' => self::PASSWORD]));

    self::assertSame(400, $this->ssoLink(['token' => $second, 'password' => self::WRONG_PASSWORD]));
    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));

    self::assertSame(200, $this->ssoLink(['token' => $second, 'password' => self::PASSWORD]));
    self::assertSame(2, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
  }

  #[Test]
  #[TestWith([UserStatus::Banned])]
  #[TestWith([UserStatus::Suspended])]
  #[TestWith([UserStatus::Deleted])]
  public function accountRestrictedInBetweenIsNotLinked(UserStatus $status): void {
    $adminToken = $this->bootAdmin();
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $token = $this->startLink();
    $this->changeStatus($adminToken, $userId, $status);

    $this->assertLinkRefused(['token' => $token, 'password' => self::PASSWORD]);
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
  }

  #[Test]
  public function accountPurgedInBetweenIsNotLinked(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $token = $this->startLink();
    $this->commandBus()->handle(new PurgeUserCommand($userId));

    $this->assertLinkRefused(['token' => $token, 'password' => self::PASSWORD]);
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
  }

  #[Test]
  public function providerDeletedInBetweenIsNotLinked(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $token = $this->startLink();
    $this->commandBus()->handle(new DeleteOAuthProviderCommand($this->providerId));

    $this->assertLinkRefused(['token' => $token, 'password' => self::PASSWORD]);
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
  }

  #[Test]
  public function providerDisabledInBetweenIsNotLinked(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $token = $this->startLink();
    $this->disableProvider();

    $this->assertLinkRefused(['token' => $token, 'password' => self::PASSWORD]);
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    self::assertSame(200, $this->loginStatus());
  }

  #[Test]
  public function pendingLinkIsFinishedWithThePasswordAfterLocalAuthIsDisabled(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    $token = $this->startLink();
    $this->disableLocalAuth();

    self::assertSame(200, $this->ssoLink(['token' => $token, 'password' => self::PASSWORD]));

    $this->assertSessionWorks($this->tokens());
    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
  }

  #[Test]
  public function accountAwaitingApprovalKeepsItsPasswordWhenTheOwnerKnowsIt(): void {
    $adminToken = $this->bootAdmin();
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD, UserStatus::Inactive);
    $token = $this->startLink();

    self::assertSame(200, $this->ssoLink(['token' => $token, 'password' => self::PASSWORD]));
    self::assertSame(['approval_required' => true, 'userId' => $userId], $this->responsePayload());
    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    $this->assertLinkRefused(['token' => $token, 'password' => self::PASSWORD]);

    $this->activate($adminToken, $userId);

    self::assertSame(200, $this->loginStatus());
    $this->assertSessionWorks($this->signInOwner());
  }

  #[Test]
  public function secondProviderOfALinkedAccountIsConfirmedOnce(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    self::assertSame(200, $this->ssoLink(['token' => $this->startLink(), 'password' => self::PASSWORD]));
    $this->createOAuthProvider(self::OTHER_PROVIDER);
    $this->identify(self::OTHER_PROVIDER);

    $token = $this->startLink(self::OTHER_PROVIDER);

    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    self::assertSame(200, $this->ssoLink(['token' => $token, 'password' => self::PASSWORD]));
    self::assertSame(2, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    $this->assertSessionWorks($this->signInOwner(self::OTHER_PROVIDER));
    $this->identify(self::PROVIDER);
    $this->assertSessionWorks($this->signInOwner());
    self::assertSame(200, $this->loginStatus());
  }

  #[Test]
  public function passwordIsAskedAgainWhenAnotherProviderReplacesTheLinkedOne(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    self::assertSame(200, $this->ssoLink(['token' => $this->startLink(), 'password' => self::PASSWORD]));
    $this->replaceProvider(self::OTHER_PROVIDER);

    $token = $this->startLink(self::OTHER_PROVIDER);

    self::assertSame(400, $this->ssoLink(['token' => $token, 'password' => self::WRONG_PASSWORD]));
    self::assertSame(['password'], $this->violatedProperties());
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));

    self::assertSame(200, $this->ssoLink(['token' => $token, 'password' => self::PASSWORD]));
    $session = $this->tokens();
    self::assertSame($userId, $this->currentUserId($session['access_token']));
    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    $this->assertSessionWorks($session);
    $this->assertSessionWorks($this->signInOwner(self::OTHER_PROVIDER));
  }

  #[Test]
  public function passwordIsAskedAgainForAnotherSubjectOfARecreatedProvider(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    self::assertSame(200, $this->ssoLink(['token' => $this->startLink(), 'password' => self::PASSWORD]));
    $this->replaceProvider(self::PROVIDER);
    $this->identify(self::PROVIDER, 'another-subject');

    $token = $this->startLink();

    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    self::assertSame(200, $this->ssoLink(['token' => $token, 'password' => self::PASSWORD]));
    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    $this->assertSessionWorks($this->signInOwner());
  }

  #[Test]
  public function passwordIsAskedOnceForTheSameSubjectOfARecreatedProvider(): void {
    $userId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
    self::assertSame(200, $this->ssoLink(['token' => $this->startLink(), 'password' => self::PASSWORD]));
    $this->replaceProvider(self::PROVIDER);

    self::assertSame(200, $this->ssoLink(['token' => $this->startLink(), 'password' => self::PASSWORD]));

    foreach (['first', 'second'] as $attempt) {
      $session = $this->signInOwner();

      self::assertSame($userId, $this->currentUserId($session['access_token']), $attempt);
      self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId), $attempt);
      $this->assertSessionWorks($session);
    }
  }

  #[Test]
  public function accountCreatedWithSsoNeedsNoPasswordWhenItsProviderIsReplaced(): void {
    $userId = $this->currentUserId($this->signInOwner()['access_token']);
    $this->replaceProvider(self::OTHER_PROVIDER);

    $this->assertLinkedWithoutAPassword($userId);
  }

  #[Test]
  public function accountCreatedWithSsoBeforeTheMigrationNeedsNoPasswordAfterIt(): void {
    $userId = $this->createUserOfThePreviousRelease();
    self::assertStringStartsWith('$2y$', $this->passwordHash($userId));
    $this->migrate();
    $this->replaceProvider(self::OTHER_PROVIDER);

    $this->assertLinkedWithoutAPassword($userId);
  }

  #[Test]
  public function accountCreatedWithSsoBeforeTheMigrationIsAskedForThePasswordAnAdminSet(): void {
    $userId = $this->createUserOfThePreviousRelease();
    $this->commandBus()->handle(new ResetPasswordCommand(self::EMAIL, self::NEW_PASSWORD));
    $this->migrate();
    $this->replaceProvider(self::OTHER_PROVIDER);

    $token = $this->startLink(self::OTHER_PROVIDER);

    self::assertSame(200, $this->ssoLink(['token' => $token, 'password' => self::NEW_PASSWORD]));
    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
  }

  #[Test]
  #[TestWith(['!', 400])]
  #[TestWith(['*0', 400])]
  #[TestWith([self::PASSWORD, 400])]
  #[TestWith(['', 422])]
  public function accountCreatedWithSsoHasNoPasswordToSignInWith(string $password, int $status): void {
    $this->signInOwner();

    self::assertSame($status, $this->loginStatus(self::EMAIL, $password));

    $this->commandBus()->handle(new ResetPasswordCommand(self::EMAIL, self::NEW_PASSWORD));
    self::assertSame(200, $this->loginStatus(self::EMAIL, self::NEW_PASSWORD));
    $this->replaceProvider(self::OTHER_PROVIDER);
    $this->startLink(self::OTHER_PROVIDER);
  }

  #[Test]
  public function restrictedAccountCreatedWithSsoIsNotLinkedAgain(): void {
    $userId = $this->currentUserId($this->signInOwner()['access_token']);
    $this->replaceProvider(self::OTHER_PROVIDER);
    $this->changeStatus($this->bootAdmin(), $userId, UserStatus::Banned);

    self::assertSame(400, $this->ssoSignIn(self::OTHER_PROVIDER));

    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
  }

  private function assertLinkedWithoutAPassword(string $userId): void {
    $session = $this->signInOwner(self::OTHER_PROVIDER);

    self::assertSame($userId, $this->currentUserId($session['access_token']));
    self::assertSame('', $this->passwordHash($userId));
    self::assertSame(1, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    $this->assertSessionWorks($session);
    $this->assertSessionWorks($this->signInOwner(self::OTHER_PROVIDER));
  }

  private function replaceProvider(string $slug): void {
    $this->commandBus()->handle(new DeleteOAuthProviderCommand($this->providerId));
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'provider_slug', self::PROVIDER));

    $this->createOAuthProvider($slug);
    $this->identify($slug);
  }

  private function createUserOfThePreviousRelease(): string {
    $this->seedLegacyStore();
    $this->useEnv(['ES_DATABASE_URL' => $this->legacyStoreUrl()]);
    $container = static::getContainer();
    /** @var UserFactory $factory */
    $factory = $container->get(UserFactory::class);
    /** @var UserStoreRepositoryInterface $users */
    $users = $container->get(UserStoreRepositoryInterface::class);
    /** @var EntityManagerInterface $entityManager */
    $entityManager = $container->get(EntityManagerInterface::class);

    $user = $factory->create(
      ID::generate(),
      Credentials::create(
        Email::fromString(self::EMAIL),
        Username::fromString(self::USERNAME),
        HashedPassword::encode(\bin2hex(\random_bytes(32))),
      ),
      DisplayName::fromString('Owner'),
    );
    $user->link($this->identity(self::PROVIDER));
    $this->recordEvents($user->getIdentifier(), (clone $user)->releaseEvents());
    $users->store($user);
    $entityManager->flush();

    return $user->getIdentifier();
  }

  /**
   * @param array<object> $events
   */
  private function recordEvents(string $userId, array $events): void {
    $inflector = new DotSeparatedSnakeCaseInflector();
    $statement = $this->legacyStore()->prepare('INSERT INTO event_store (event_id, aggregate_root_id, version, payload) VALUES (?, ?, ?, ?)');

    foreach (\array_values($events) as $index => $event) {
      self::assertInstanceOf(SerializablePayload::class, $event);
      $statement->execute([
        ID::generate()->toString(),
        $userId,
        $index + 1,
        \json_encode([
          'headers' => [
            '__event_type' => $inflector->classNameToType($event::class),
            '__time_of_recording' => new \DateTimeImmutable()->format('Y-m-d H:i:s.uO'),
          ],
          'payload' => $event->toPayload(),
        ], JSON_THROW_ON_ERROR),
      ]);
    }
  }

  private function migrate(): void {
    /** @var DataMigrationRunner $runner */
    $runner = static::getContainer()->get(DataMigrationRunner::class);
    $migration = $runner->findByVersion(Migration20261224191829::class);
    self::assertNotNull($migration);

    $migration->up();
  }

  private function identify(string $provider, string $subject = self::SUBJECT): void {
    StubOAuthAdapter::setIdentity($this->identity($provider, $subject));
  }

  private function identity(string $provider, string $subject = self::SUBJECT): OAuthIdentity {
    return new OAuthIdentity(
      OAuthSubject::fromPrimitives($provider, $subject),
      Email::fromString(self::EMAIL),
      DisplayName::fromString('Owner'),
      true,
    );
  }

  /**
   * @param array<string, mixed> $body
   */
  private function ssoLink(array $body): int {
    return $this->apiRequest(
      'POST',
      '/api/auth/sso/link',
      null,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode($body, JSON_THROW_ON_ERROR),
    );
  }

  private function startLink(string $provider = self::PROVIDER): string {
    self::assertSame(200, $this->ssoSignIn($provider), (string) $this->client->getResponse()->getContent());

    $payload = $this->responsePayload();
    self::assertTrue($payload['link_required'] ?? false, (string) $this->client->getResponse()->getContent());
    self::assertIsString($payload['token'] ?? null);

    return $payload['token'];
  }

  /**
   * @param array<string, mixed> $body
   */
  private function assertLinkRefused(array $body): void {
    self::assertSame(400, $this->ssoLink($body), (string) $this->client->getResponse()->getContent());
    self::assertSame(['credentials'], $this->violatedProperties());
    self::assertStringContainsString(self::RESTART, (string) $this->client->getResponse()->getContent());
  }

  /**
   * @param array{access_token: string, refresh_token: string} $session
   */
  private function assertUntouched(string $userId, array $session, string $apiKey): void {
    self::assertSame(0, $this->countRowsByColumn('oauth_link', 'user_id', $userId));
    self::assertSame(200, $this->loginStatus());
    self::assertSame(201, $this->externalUpload($apiKey));
    self::assertSame(200, $this->apiRequest('GET', '/api/user', $session['access_token']));
  }

  private function signUpStranger(): void {
    $status = $this->signUp(self::EMAIL, self::USERNAME);

    self::assertContains($status, [200, 201, 204], (string) $this->client->getResponse()->getContent());
  }

  /**
   * @return array{access_token: string, refresh_token: string}
   */
  private function signInOwner(string $provider = self::PROVIDER): array {
    $status = $this->ssoSignIn($provider);
    self::assertSame(200, $status, (string) $this->client->getResponse()->getContent());

    return $this->tokens();
  }

  /**
   * @return array{access_token: string, refresh_token: string}
   */
  private function tokens(): array {
    /** @var array{access_token: string, refresh_token: string} $payload */
    $payload = $this->responsePayload();
    self::assertArrayHasKey('access_token', $payload);
    self::assertArrayHasKey('refresh_token', $payload);

    return $payload;
  }

  /**
   * @param array{access_token: string, refresh_token: string} $session
   */
  private function assertSessionWorks(array $session): void {
    self::assertSame(200, $this->apiRequest('GET', '/api/user', $session['access_token']));
    self::assertSame(200, $this->refreshStatus($session['refresh_token']));
  }

  private function loginStatus(string $username = self::USERNAME, string $password = self::PASSWORD): int {
    return $this->apiRequest(
      'POST',
      '/api/auth/login',
      null,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['username' => $username, 'password' => $password], JSON_THROW_ON_ERROR),
    );
  }

  private function passwordHash(string $userId): string {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $hash = $entityManager->getConnection()->fetchOne('SELECT password FROM "user" WHERE uuid = :uuid', ['uuid' => $userId]);
    self::assertIsString($hash);

    return $hash;
  }

  private function currentUserId(string $token): string {
    self::assertSame(200, $this->apiRequest('GET', '/api/user', $token));

    $userId = $this->extractId((string) $this->client->getResponse()->getContent());
    self::assertNotSame('', $userId);

    return $userId;
  }

  private function externalUpload(string $apiKey): int {
    return $this->uploadImageWithFields($apiKey, [], '/api/external/upload');
  }

  private function activate(string $adminToken, string $userId): void {
    $this->changeStatus($adminToken, $userId, UserStatus::Active);
  }

  private function changeStatus(string $adminToken, string $userId, UserStatus $status): void {
    $response = $this->apiRequest(
      'PATCH',
      '/api/user/status',
      $adminToken,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['id' => $userId, 'status' => $status->value], JSON_THROW_ON_ERROR),
    );

    self::assertSame(200, $response, (string) $this->client->getResponse()->getContent());
  }

  private function disableProvider(): void {
    $command = new UpdateOAuthProviderCommand(enabled: false);

    $this->commandBus()->handleSync($command->withContext(['id' => $this->providerId]));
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
