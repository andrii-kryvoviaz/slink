<?php

declare(strict_types=1);

namespace Unit\Slink\User\Application\Command\SsoSignIn;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Command\SsoSignIn\SsoSignInCommand;
use Slink\User\Application\Command\SsoSignIn\SsoSignInHandler;
use Slink\User\Application\Service\OAuthUserResolverInterface;
use Slink\User\Application\Service\Session;
use Slink\User\Domain\Contracts\AuthProviderInterface;
use Slink\User\Domain\Contracts\OAuthAdapterInterface;
use Slink\User\Domain\Contracts\OAuthLinkManagerInterface;
use Slink\User\Domain\Contracts\OAuthStateManagerInterface;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Exception\OAuthLinkRequiredException;
use Slink\User\Domain\Exception\UserPendingApprovalException;
use Slink\User\Domain\RefreshTokenSet;
use Slink\User\Domain\Repository\UserRepositoryInterface;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\User;
use Slink\User\Domain\ValueObject\Auth\TokenPair;
use Slink\User\Domain\ValueObject\Email;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationRequest;
use Slink\User\Domain\ValueObject\OAuth\LinkToken;
use Slink\User\Domain\ValueObject\OAuth\OAuthContext;
use Slink\User\Domain\ValueObject\OAuth\OAuthIdentity;
use Slink\User\Domain\ValueObject\OAuth\PendingLink;
use Slink\User\Domain\ValueObject\OAuth\PkceChallenge;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;
use Slink\User\Domain\ValueObject\OAuth\RedirectUri;
use Tests\Traits\PrivatePropertyTrait;
use Tests\Traits\TransactionTrait;

final class SsoSignInHandlerTest extends TestCase {
  use TransactionTrait;

  use PrivatePropertyTrait;

  private const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
  private const string CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

  #[Test]
  public function itAuthenticatesOnHappyPath(): void {
    $identity = $this->createMockIdentity();
    $tokenPair = $this->createMockTokenPair();

    $user = $this->createMock(User::class);
    $user->method('getStatus')->willReturn(UserStatus::Active);
    $user->method('needsConfirmation')->willReturn(false);
    $user->method('getIdentifier')->willReturn('user-id-123');
    $user->expects($this->once())->method('link')->with($identity);
    $user->expects($this->once())->method('authenticate');

    $refreshTokenSet = $this->createStub(RefreshTokenSet::class);
    $this->setPrivateProperty($user, 'refreshToken', $refreshTokenSet);

    [$oauthAdapter, $userResolver, $userStore, $authProvider] = $this->createMockDependencies($identity, $user);

    $userStore->expects($this->exactly(2))
      ->method('store')
      ->with($user);

    $authProvider->expects($this->once())
      ->method('generateTokenPair')
      ->with($user)
      ->willReturn($tokenPair);

    $handler = $this->createHandler($oauthAdapter, $userResolver, $userStore, $authProvider);

    $command = new SsoSignInCommand('auth-code-xyz', 'state-abc', self::VERIFIER);

    $result = $handler($command);

    $this->assertSame($tokenPair, $result);
  }

  #[Test]
  public function itThrowsWhenUserPendingApproval(): void {
    $identity = $this->createMockIdentity();

    $user = $this->createStub(User::class);
    $user->method('getStatus')->willReturn(UserStatus::Inactive);
    $user->method('needsConfirmation')->willReturn(false);
    $user->method('getIdentifier')->willReturn('user-id-456');

    [$oauthAdapter, $userResolver, $userStore, $authProvider] = $this->createMockDependencies($identity, $user);

    $userStore->expects($this->once())->method('store')->with($user);

    $authProvider->expects($this->never())->method('generateTokenPair');

    $handler = $this->createHandler($oauthAdapter, $userResolver, $userStore, $authProvider);

    $command = new SsoSignInCommand('auth-code-xyz', 'state-abc', self::VERIFIER);

    $this->expectException(UserPendingApprovalException::class);

    $handler($command);
  }

  #[Test]
  public function itThrowsWhenUserRestricted(): void {
    $identity = $this->createMockIdentity();

    $user = $this->createStub(User::class);
    $user->method('getStatus')->willReturn(UserStatus::Banned);
    $user->method('getIdentifier')->willReturn('user-id-789');

    [$oauthAdapter, $userResolver, $userStore, $authProvider] = $this->createMockDependencies($identity, $user);

    $userStore->expects($this->never())->method('store');

    $authProvider->expects($this->never())->method('generateTokenPair');

    $handler = $this->createHandler($oauthAdapter, $userResolver, $userStore, $authProvider);

    $command = new SsoSignInCommand('auth-code-xyz', 'state-abc', self::VERIFIER);

    $this->expectException(InvalidCredentialsException::class);

    $handler($command);
  }

  #[Test]
  public function itAsksForConfirmationInsteadOfChangingAnUnlinkedAccount(): void {
    $userId = ID::generate();
    $identity = $this->createMockIdentity();
    $token = LinkToken::generate();
    $email = Email::fromString('owner@local.test');

    $user = $this->createMock(User::class);
    $user->method('getStatus')->willReturn(UserStatus::Active);
    $user->method('getIdentifier')->willReturn($userId->toString());
    $user->method('getEmail')->willReturn($email);
    $user->expects($this->once())->method('needsConfirmation')->with($identity)->willReturn(true);
    $user->expects($this->never())->method('link');

    [$oauthAdapter, $userResolver, $userStore, $authProvider] = $this->createMockDependencies($identity, $user);
    $userStore->expects($this->never())->method('store');
    $authProvider->expects($this->never())->method('generateTokenPair');

    $linkManager = $this->createMock(OAuthLinkManagerInterface::class);
    $linkManager->expects($this->once())
      ->method('store')
      ->with($this->callback(fn (PendingLink $link): bool => $link->getUserId()->toString() === $userId->toString() && $link->getIdentity() === $identity))
      ->willReturn($token);

    $handler = $this->createHandler($oauthAdapter, $userResolver, $userStore, $authProvider, $linkManager);

    try {
      $handler(new SsoSignInCommand('auth-code-xyz', 'state-abc', self::VERIFIER));
      $this->fail('An unlinked account was signed in without confirmation');
    } catch (OAuthLinkRequiredException $exception) {
      $this->assertSame($token, $exception->getToken());
      $this->assertSame($email, $exception->getEmail());
      $this->assertStringNotContainsString($token->toString(), $exception->getMessage());
      $this->assertStringNotContainsString($email->toString(), $exception->getMessage());
    }
  }

  private function createHandler(
    OAuthAdapterInterface $oauthAdapter,
    OAuthUserResolverInterface $userResolver,
    UserStoreRepositoryInterface $userStore,
    AuthProviderInterface $authProvider,
    ?OAuthLinkManagerInterface $linkManager = null,
  ): SsoSignInHandler {
    return new SsoSignInHandler(
      $oauthAdapter,
      $this->createStateManager(),
      $linkManager ?? $this->createStub(OAuthLinkManagerInterface::class),
      $userResolver,
      $this->createStub(UserRepositoryInterface::class),
      $userStore,
      new Session($userStore, $authProvider, $this->entityManager()),
      $this->createStub(LoggerInterface::class),
    );
  }

  private function createStateManager(): OAuthStateManagerInterface {
    $request = AuthorizationRequest::start(ProviderSlug::fromString('google'), RedirectUri::fromString('https://app.test/profile/sso/callback'));

    $stateManager = $this->createStub(OAuthStateManagerInterface::class);
    $stateManager->method('consume')->willReturn(OAuthContext::create($request, PkceChallenge::fromString(self::CHALLENGE)));

    return $stateManager;
  }

  private function createMockIdentity(): OAuthIdentity {
    return $this->createStub(OAuthIdentity::class);
  }

  /**
   * @return array{OAuthAdapterInterface, OAuthUserResolverInterface, MockObject&UserStoreRepositoryInterface, MockObject&AuthProviderInterface}
   */
  private function createMockDependencies(OAuthIdentity $identity, User $user): array {
    $oauthAdapter = $this->createStub(OAuthAdapterInterface::class);
    $oauthAdapter->method('exchangeCode')->willReturn($identity);

    $userResolver = $this->createStub(OAuthUserResolverInterface::class);
    $userResolver->method('resolve')->willReturn($user);

    $userStore = $this->createMock(UserStoreRepositoryInterface::class);

    $authProvider = $this->createMock(AuthProviderInterface::class);

    return [$oauthAdapter, $userResolver, $userStore, $authProvider];
  }

  private function createMockTokenPair(): TokenPair {
    $tokenPair = $this->createStub(TokenPair::class);
    $futureTimestamp = time() + 3600;
    $tokenPair->method('getRefreshToken')->willReturn('550e8400-e29b-41d4-a716-446655440000.' . $futureTimestamp);
    $tokenPair->method('getAccessToken')->willReturn('eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9');
    return $tokenPair;
  }
}
