<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Auth;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1186')]
final class LocalAuthAccessRuleTest extends HttpTestCase {
  private const string REFUSAL_MESSAGE = 'Local authentication is disabled';
  private const string REFUSAL_TITLE = 'Symfony.Component.HttpKernel.Exception.AccessDeniedHttpException';
  private const string LOGIN = '/api/auth/login';
  private const string SIGNUP = '/api/auth/signup';
  private const string CHANGE_PASSWORD = '/api/user/change-password';

  private const string MEMBER_EMAIL = 'member@local.test';
  private const string MEMBER_NAME = 'memberuser';

  protected function setUp(): void {
    parent::setUp();

    $this->createOAuthProvider('acme');
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function anonymousEntryPointProvider(): iterable {
    yield 'sign-in' => [self::LOGIN];
    yield 'signup' => [self::SIGNUP];
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function signedInEntryPointProvider(): iterable {
    foreach (['member', 'admin'] as $caller) {
      yield $caller . ' on sign-in' => [$caller, self::LOGIN];
      yield $caller . ' on signup' => [$caller, self::SIGNUP];
      yield $caller . ' on change-password' => [$caller, self::CHANGE_PASSWORD];
    }
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function invalidBodyProvider(): iterable {
    yield 'sign-in with no fields' => [self::LOGIN, '{}'];
    yield 'sign-in with blank fields' => [self::LOGIN, '{"username":"","password":""}'];
    yield 'signup with no fields' => [self::SIGNUP, '{}'];
    yield 'signup with a mismatched confirmation' => [
      self::SIGNUP,
      '{"email":"fresh@local.test","username":"freshuser","password":"Password123!","confirm":"Different123!"}',
    ];
    yield 'change-password with no fields' => [self::CHANGE_PASSWORD, '{}'];
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function malformedBodyProvider(): iterable {
    yield from self::invalidBodyProvider();

    yield 'sign-in with unparseable JSON' => [self::LOGIN, '{not json'];
    yield 'signup with unparseable JSON' => [self::SIGNUP, '{not json'];
    yield 'change-password with unparseable JSON' => [self::CHANGE_PASSWORD, '{not json'];
  }

  #[Test]
  #[DataProvider('anonymousEntryPointProvider')]
  public function itRefusesAnAnonymousCaller(string $path): void {
    $this->saveLocalAuthEnabled(false);

    $this->post($path, $this->validBody($path));

    $this->assertRefused();
  }

  #[Test]
  #[DataProvider('signedInEntryPointProvider')]
  public function itRefusesASignedInCallerWhateverTheirRole(string $caller, string $path): void {
    $token = $this->signIn($caller);
    $this->saveLocalAuthEnabled(false);

    $this->post($path, $this->validBody($path), $token);

    $this->assertRefused();
  }

  #[Test]
  #[DataProvider('malformedBodyProvider')]
  public function itKeepsTheValidationAnswerToAMalformedBodyWhenLocalAuthIsOff(string $path, string $body): void {
    $token = $this->signIn('member');
    $this->saveLocalAuthEnabled(true);
    $this->post($path, $body, $token);
    $withLocalAuthOn = $this->lastResponse();

    $this->saveLocalAuthEnabled(false);

    self::assertSame(422, $this->post($path, $body, $token));
    self::assertSame($withLocalAuthOn, $this->lastResponse());

    $this->post($path, $this->validBody($path), $token);
    $this->assertRefused();
  }

  #[Test]
  public function itKeepsTheAnswerToAChangePasswordCallWithNoSignedInUser(): void {
    $this->saveLocalAuthEnabled(true);
    $this->post(self::CHANGE_PASSWORD, $this->validBody(self::CHANGE_PASSWORD));
    $withLocalAuthOn = $this->lastResponse();

    $this->saveLocalAuthEnabled(false);
    $this->post(self::CHANGE_PASSWORD, $this->validBody(self::CHANGE_PASSWORD));

    self::assertSame(401, $this->client->getResponse()->getStatusCode());
    self::assertSame($withLocalAuthOn, $this->lastResponse());
  }

  private function saveLocalAuthEnabled(bool $enabled): void {
    $this->saveSettings('user', [
      'approvalRequired' => false,
      'allowRegistration' => true,
      'localAuthEnabled' => $enabled,
      'password' => [
        'minLength' => 8,
        'requirements' => 0,
      ],
    ]);
  }

  private function signIn(string $caller): string {
    if ($caller === 'admin') {
      return $this->bootAdmin();
    }

    $this->createUser(self::MEMBER_EMAIL, self::MEMBER_NAME, self::PASSWORD);

    return $this->login(self::MEMBER_NAME, self::PASSWORD);
  }

  private function validBody(string $path): string {
    $fields = match ($path) {
      self::LOGIN => ['username' => self::MEMBER_NAME, 'password' => self::PASSWORD],
      self::SIGNUP => [
        'email' => 'fresh@local.test',
        'username' => 'freshuser',
        'password' => self::PASSWORD,
        'confirm' => self::PASSWORD,
      ],
      default => [
        'old_password' => self::PASSWORD,
        'password' => 'NewPassword456!',
        'confirm' => 'NewPassword456!',
      ],
    };

    return \json_encode($fields, JSON_THROW_ON_ERROR);
  }

  private function post(string $path, string $body, ?string $token = null): int {
    return $this->apiRequest('POST', $path, $token, ['CONTENT_TYPE' => 'application/json'], $body);
  }

  private function assertRefused(): void {
    $response = $this->client->getResponse();
    $error = $this->responsePayload()['error'] ?? [];

    self::assertSame(403, $response->getStatusCode(), (string) $response->getContent());
    self::assertSame(self::REFUSAL_MESSAGE, $error['message'] ?? null);
    self::assertSame(self::REFUSAL_TITLE, $error['title'] ?? null);
  }

  /**
   * @return array{int, string}
   */
  private function lastResponse(): array {
    $response = $this->client->getResponse();

    return [$response->getStatusCode(), (string) $response->getContent()];
  }
}
