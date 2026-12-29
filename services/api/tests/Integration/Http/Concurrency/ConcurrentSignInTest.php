<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Concurrency;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Application\Command\CommandBusInterface;
use Slink\User\Application\Command\ResetPassword\ResetPasswordCommand;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Infrastructure\ReadModel\View\RefreshTokenView;

#[Group('sc-1203')]
final class ConcurrentSignInTest extends ConcurrentRequestTestCase {
  private const string EMAIL = 'concurrent-member@local.test';
  private const string USERNAME = 'concurrentmember';
  private const string NEW_PASSWORD = 'NewPassword456!';

  private string $memberId = '';

  protected function setUp(): void {
    parent::setUp();

    $this->memberId = $this->createUser(self::EMAIL, self::USERNAME, self::PASSWORD);
  }

  /**
   * @return array{status: int, refreshToken: string}
   */
  private function signInFromAnotherKernel(): array {
    return $this->sessionFrom($this->requestFromAnotherKernel('POST', '/api/auth/login', null, [
      'username' => self::USERNAME,
      'password' => self::PASSWORD,
    ]));
  }

  /**
   * @return array{status: int, refreshToken: string}
   */
  private function refreshFromAnotherKernel(string $refreshToken): array {
    return $this->sessionFrom($this->requestFromAnotherKernel('POST', '/api/auth/refresh', null, [
      'refresh_token' => $refreshToken,
    ]));
  }

  /**
   * @param array{status: int, body: string} $response
   * @return array{status: int, refreshToken: string}
   */
  private function sessionFrom(array $response): array {
    self::assertSame(200, $response['status'], $response['body']);

    /** @var array{refresh_token: string} $payload */
    $payload = \json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);

    return ['status' => $response['status'], 'refreshToken' => $payload['refresh_token']];
  }

  private function assertSessionsStillRefresh(string ...$refreshTokens): void {
    foreach ($refreshTokens as $refreshToken) {
      self::assertSame(200, $this->refreshStatus($refreshToken));
    }
  }

  #[Test]
  public function overlappingSignInsOfOneUserAllSucceed(): void {
    $overlapping = null;

    $this->beforeTheNextTransaction(function () use (&$overlapping): void {
      $overlapping = $this->signInFromAnotherKernel();
    });

    $session = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);

    self::assertIsArray($overlapping);
    $this->assertSessionsStillRefresh($session['refresh_token'], $overlapping['refreshToken']);
  }

  #[Test]
  public function overlappingTokenRefreshesOfOneUserAllSucceed(): void {
    $firstSession = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $secondSession = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $overlapping = null;

    $this->beforeTheNextTransaction(function () use (&$overlapping, $secondSession): void {
      $overlapping = $this->refreshFromAnotherKernel($secondSession['refresh_token']);
    });

    self::assertSame(200, $this->refreshStatus($firstSession['refresh_token']));

    self::assertIsArray($overlapping);
    $this->assertSessionsStillRefresh($overlapping['refreshToken']);
  }

  #[Test]
  public function overlappingRefreshesOfOneTokenLetExactlyOneThrough(): void {
    $session = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $overlapping = null;

    $this->beforeTheNextTransaction(function () use (&$overlapping, $session): void {
      $overlapping = $this->requestFromAnotherKernel('POST', '/api/auth/refresh', null, [
        'refresh_token' => $session['refresh_token'],
      ]);
    });

    $status = $this->refreshStatus($session['refresh_token']);

    self::assertIsArray($overlapping);
    $winner = ['status' => $status, 'body' => (string) $this->client->getResponse()->getContent()];
    $loser = $overlapping;

    if ($status !== 200) {
      [$winner, $loser] = [$loser, $winner];
    }

    self::assertSame(400, $loser['status'], $loser['body']);
    $this->assertSessionsStillRefresh($this->sessionFrom($winner)['refreshToken']);
  }

  #[Test]
  public function aSignInOverlappingATokenRefreshOfOneUserBothSucceed(): void {
    $session = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $overlapping = null;

    $this->beforeTheNextTransaction(function () use (&$overlapping): void {
      $overlapping = $this->signInFromAnotherKernel();
    });

    self::assertSame(200, $this->refreshStatus($session['refresh_token']));

    self::assertIsArray($overlapping);
    $this->assertSessionsStillRefresh($overlapping['refreshToken']);
  }

  #[Test]
  public function aSignInOverlappingAPasswordChangeOpensNoSession(): void {
    $token = $this->login(self::USERNAME, self::PASSWORD);
    $overlapping = null;

    $this->beforeTheNextTransaction(function () use (&$overlapping, $token): void {
      $overlapping = $this->requestFromAnotherKernel('POST', '/api/user/change-password', $token, [
        'old_password' => self::PASSWORD,
        'password' => self::NEW_PASSWORD,
        'confirm' => self::NEW_PASSWORD,
      ]);
    });

    $status = $this->sendJson('POST', '/api/auth/login', null, ['username' => self::USERNAME, 'password' => self::PASSWORD]);

    self::assertIsArray($overlapping);
    $this->assertSessionsStillRefresh($this->sessionFrom($overlapping)['refreshToken']);
    self::assertSame(400, $status, (string) $this->client->getResponse()->getContent());
    self::assertSame(1, $this->rows('refresh_token'));
  }

  #[Test]
  public function aSignInOverlappingABanOpensNoSession(): void {
    $adminToken = $this->bootAdmin();
    $sessions = $this->rows('refresh_token');
    $overlapping = null;

    $this->beforeTheNextTransaction(function () use (&$overlapping, $adminToken): void {
      $overlapping = $this->requestFromAnotherKernel('PATCH', '/api/user/status', $adminToken, [
        'id' => $this->memberId,
        'status' => UserStatus::Banned->value,
      ]);
    });

    $status = $this->sendJson('POST', '/api/auth/login', null, ['username' => self::USERNAME, 'password' => self::PASSWORD]);

    self::assertSame(200, $overlapping['status'] ?? null);
    self::assertSame(400, $status, (string) $this->client->getResponse()->getContent());
    self::assertSame($sessions, $this->rows('refresh_token'));
  }

  #[Test]
  public function anApiKeyRequestOverlappingAPasswordResetCreatesNoKey(): void {
    $token = $this->login(self::USERNAME, self::PASSWORD);
    $this->createApiKey($token);
    self::assertSame(1, $this->rows('api_key'));

    $this->beforeTheNextTransaction(function (): void {
      /** @var CommandBusInterface $bus */
      $bus = $this->independentContainer()->get(CommandBusInterface::class);
      $bus->handle(new ResetPasswordCommand(self::EMAIL, self::NEW_PASSWORD));
    });

    self::assertSame(400, $this->sendJson('POST', '/api/user/api-keys', $token, ['name' => 'late-key']));
    self::assertSame(0, $this->rows('api_key'));
  }

  #[Test]
  public function aTokenRefreshReadsTheSessionWhileNobodyElseCanWrite(): void {
    $session = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $path = $this->connection()->getParams()['path'] ?? null;
    self::assertIsString($path);
    $refusal = null;

    $this->afterTheNextLoadOf(RefreshTokenView::class, function () use (&$refusal, $path): void {
      try {
        new \PDO('sqlite:' . $path, options: [\PDO::ATTR_TIMEOUT => 0])->exec('DELETE FROM refresh_token');
      } catch (\PDOException $failure) {
        $refusal = $failure->getMessage();
      }
    });

    self::assertSame(200, $this->refreshStatus($session['refresh_token']));
    self::assertStringContainsString('database is locked', (string) $refusal);
  }

  #[Test]
  public function aTokenRefreshThatFailsKeepsTheSession(): void {
    $session = $this->authenticateWithRefreshToken(self::USERNAME, self::PASSWORD);
    $rows = null;

    $this->beforeTheNextFlush(function () use (&$rows): void {
      $rows = $this->rows('refresh_token');

      throw new \RuntimeException('injected failure');
    });

    self::assertSame(500, $this->refreshStatus($session['refresh_token']));
    self::assertSame(0, $rows);
    self::assertSame(1, $this->rows('refresh_token'));
    $this->assertSessionsStillRefresh($session['refresh_token']);
  }

  private function rows(string $table): int {
    return (int) $this->connection()->fetchOne(\sprintf('SELECT COUNT(*) FROM "%s"', $table));
  }
}
