<?php

declare(strict_types=1);

namespace Unit\Slink\User\Application\Command\SsoAuthorize;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Slink\User\Application\Command\SsoAuthorize\SsoAuthorizeCommand;
use Slink\User\Application\Command\SsoAuthorize\SsoAuthorizeHandler;
use Slink\User\Domain\Contracts\OAuthAdapterInterface;
use Slink\User\Domain\Contracts\OAuthStateManagerInterface;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Repository\OAuthProviderRepositoryInterface;
use Slink\User\Domain\ValueObject\OAuth\AuthorizationRequest;
use Slink\User\Domain\ValueObject\OAuth\OAuthContext;
use Slink\User\Domain\ValueObject\OAuth\PkceVerifier;
use Slink\User\Domain\ValueObject\OAuth\ProviderSlug;
use Slink\User\Infrastructure\ReadModel\View\OAuthProviderView;

final class SsoAuthorizeHandlerTest extends TestCase {
  private const string VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
  private const string CHALLENGE = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

  #[Test]
  public function itReturnsAuthUrlAndStoresTheLoginBoundToTheChallenge(): void {
    $providerView = $this->createStub(OAuthProviderView::class);
    $providerView->method('isEnabled')->willReturn(true);
    $providerView->method('getSlug')->willReturn(ProviderSlug::fromString('google'));

    $repository = $this->createMock(OAuthProviderRepositoryInterface::class);
    $repository->expects($this->once())
      ->method('findByProvider')
      ->with($this->equalTo(ProviderSlug::fromString('google')))
      ->willReturn($providerView);

    $expectedUrl = 'https://accounts.google.com/o/oauth2/v2/auth?client_id=xxx';

    $oauthAdapter = $this->createMock(OAuthAdapterInterface::class);
    $oauthAdapter->expects($this->once())
      ->method('getAuthorizationUrl')
      ->with(
        $providerView,
        $this->isInstanceOf(AuthorizationRequest::class),
      )
      ->willReturn($expectedUrl);

    $stored = null;
    $stateManager = $this->createStub(OAuthStateManagerInterface::class);
    $stateManager->method('store')->willReturnCallback(function (OAuthContext $context) use (&$stored): void {
      $stored = $context;
    });

    $handler = new SsoAuthorizeHandler($repository, $oauthAdapter, $stateManager, $this->createStub(LoggerInterface::class), 'http://localhost:3000');

    $result = $handler(new SsoAuthorizeCommand('google', self::CHALLENGE));

    $this->assertSame($expectedUrl, $result->getUrl());
    $this->assertInstanceOf(OAuthContext::class, $stored);
    $this->assertTrue($stored->getState()->equals($result->getState()));
    $this->assertTrue($stored->isBoundTo(PkceVerifier::fromString(self::VERIFIER)));
    $this->assertSame('http://localhost:3000/profile/sso/callback', $stored->getRequest()->getRedirectUri()->toString());
  }

  #[Test]
  public function itThrowsWhenProviderNotFound(): void {
    $repository = $this->createStub(OAuthProviderRepositoryInterface::class);
    $repository->method('findByProvider')->willReturn(null);

    $oauthAdapter = $this->createMock(OAuthAdapterInterface::class);
    $oauthAdapter->expects($this->never())->method('getAuthorizationUrl');

    $handler = new SsoAuthorizeHandler($repository, $oauthAdapter, $this->createStub(OAuthStateManagerInterface::class), $this->createStub(LoggerInterface::class), 'http://localhost:3000');

    $command = new SsoAuthorizeCommand('google', self::CHALLENGE);

    $this->expectException(InvalidCredentialsException::class);

    $handler($command);
  }

  #[Test]
  public function itThrowsWhenProviderDisabled(): void {
    $providerView = $this->createStub(OAuthProviderView::class);
    $providerView->method('isEnabled')->willReturn(false);

    $repository = $this->createStub(OAuthProviderRepositoryInterface::class);
    $repository->method('findByProvider')->willReturn($providerView);

    $oauthAdapter = $this->createMock(OAuthAdapterInterface::class);
    $oauthAdapter->expects($this->never())->method('getAuthorizationUrl');

    $handler = new SsoAuthorizeHandler($repository, $oauthAdapter, $this->createStub(OAuthStateManagerInterface::class), $this->createStub(LoggerInterface::class), 'http://localhost:3000');

    $command = new SsoAuthorizeCommand('google', self::CHALLENGE);

    $this->expectException(InvalidCredentialsException::class);

    $handler($command);
  }
}
