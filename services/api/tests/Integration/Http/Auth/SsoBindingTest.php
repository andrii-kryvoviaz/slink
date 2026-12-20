<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Auth;

use PHPUnit\Framework\Attributes\Test;
use Slink\User\Domain\ValueObject\DisplayName;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;
use Slink\User\Domain\ValueObject\OAuth\OAuthSubject;
use Tests\Integration\Http\Double\StubOAuthAdapter;
use Tests\Integration\Http\HttpTestCase;

final class SsoBindingTest extends HttpTestCase {
  private const string PROVIDER = 'acme';
  private const string EMAIL = 'sso-binding@local.test';
  private const string FOREIGN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

  protected function setUp(): void {
    parent::setUp();

    StubOAuthAdapter::reset();
    $this->allowRegistration();
    $this->createOAuthProvider(self::PROVIDER);
    StubOAuthAdapter::setIdentity(new OAuthIdentity(
      OAuthSubject::fromPrimitives(self::PROVIDER, 'subject-binding'),
      Email::fromString(self::EMAIL),
      DisplayName::fromString('Sso Binding'),
      true,
    ));
  }

  protected function tearDown(): void {
    parent::tearDown();

    StubOAuthAdapter::reset();
  }

  #[Test]
  public function itSignsInWithTheVerifierOfTheLogin(): void {
    $status = $this->ssoSignIn(self::PROVIDER);

    self::assertSame(200, $status, (string) $this->client->getResponse()->getContent());
    self::assertNotEmpty($this->responsePayload()['access_token'] ?? null);
  }

  #[Test]
  public function itRejectsVerifierThatDoesNotBelongToTheLogin(): void {
    $state = $this->ssoState(self::PROVIDER);

    $status = $this->ssoToken($state, self::FOREIGN);

    $this->assertRejected($status);
  }

  #[Test]
  public function itRejectsStateThatNoLoginStarted(): void {
    $this->ssoState(self::PROVIDER);

    $status = $this->ssoToken(self::FOREIGN);

    $this->assertRejected($status);
  }

  #[Test]
  public function itRejectsSecondUseOfTheSameState(): void {
    $state = $this->ssoState(self::PROVIDER);
    self::assertSame(200, $this->ssoToken($state));

    $status = $this->ssoToken($state);

    self::assertSame(400, $status, (string) $this->client->getResponse()->getContent());
  }

  #[Test]
  public function itRejectsMalformedIssuer(): void {
    $state = $this->ssoState(self::PROVIDER);

    $status = $this->apiRequest(
      'POST',
      '/api/auth/sso/token',
      null,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode([
        'code' => 'auth-code-123',
        'state' => $state,
        'code_verifier' => self::VERIFIER,
        'iss' => 'not an issuer',
      ], JSON_THROW_ON_ERROR),
    );

    $this->assertRejected($status);
  }

  #[Test]
  public function itRejectsTheLoginWhenTheVerifierIsMissing(): void {
    $state = $this->ssoState(self::PROVIDER);

    $status = $this->ssoToken($state, null);

    $this->assertInvalid($status, 'codeVerifier');
  }

  #[Test]
  public function itRejectsMalformedVerifier(): void {
    $state = $this->ssoState(self::PROVIDER);

    $status = $this->ssoToken($state, 'short');

    $this->assertRejected($status);
  }

  #[Test]
  public function itRejectsMalformedChallenge(): void {
    $status = $this->ssoAuthorize(self::PROVIDER, 'not-a-challenge');

    self::assertSame(400, $status, (string) $this->client->getResponse()->getContent());
    self::assertArrayNotHasKey('state', $this->responsePayload());
  }

  #[Test]
  public function itRejectsMissingChallenge(): void {
    $status = $this->apiRequest(
      'POST',
      '/api/auth/sso/authorize',
      null,
      ['CONTENT_TYPE' => 'application/json'],
      \json_encode(['provider' => self::PROVIDER], JSON_THROW_ON_ERROR),
    );

    $this->assertInvalid($status, 'codeChallenge');
  }

  private function assertRejected(int $status): void {
    self::assertSame(400, $status, (string) $this->client->getResponse()->getContent());
    self::assertStringContainsString('Sign-in could not be completed. Please start again.', (string) $this->client->getResponse()->getContent());
    self::assertArrayNotHasKey('access_token', $this->responsePayload());
    self::assertSame(0, $this->countRowsByColumn('user', 'email', self::EMAIL));
  }

  private function assertInvalid(int $status, string $property): void {
    self::assertSame(422, $status, (string) $this->client->getResponse()->getContent());

    $error = $this->responsePayload()['error'] ?? [];
    self::assertIsArray($error);
    self::assertSame('Validation Error', $error['message'] ?? null);
    self::assertContains($property, $this->violatedProperties());
  }
}
