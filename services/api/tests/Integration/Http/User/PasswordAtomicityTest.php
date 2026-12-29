<?php

declare(strict_types=1);

namespace Tests\Integration\Http\User;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Console\Boot\RunsBootCommand;
use Tests\Integration\Http\HttpTestCase;

final class PasswordAtomicityTest extends HttpTestCase {
  use RunsBootCommand;

  private const string NEW_PASSWORD = 'NewPassword456!';

  #[Test]
  public function aPasswordChangeThatCannotOpenItsSessionChangesNothing(): void {
    $this->createUser('atomic-change@local.test', 'atomicchange', self::PASSWORD);
    $token = $this->login('atomicchange', self::PASSWORD);

    $status = $this->whileFailing('BEFORE INSERT ON refresh_token', fn (): int => $this->sendJson('POST', '/api/user/change-password', $token, [
      'old_password' => self::PASSWORD,
      'password' => self::NEW_PASSWORD,
      'confirm' => self::NEW_PASSWORD,
    ]));

    self::assertSame(500, $status);
    self::assertSame([200, 400], [$this->signIn('atomicchange', self::PASSWORD), $this->signIn('atomicchange', self::NEW_PASSWORD)]);
  }

  #[Test]
  public function aPasswordResetThatCannotRevokeTheApiKeysChangesNothing(): void {
    $this->createUser('atomic-reset@local.test', 'atomicreset', self::PASSWORD);
    $token = $this->login('atomicreset', self::PASSWORD);
    self::assertContains($this->sendJson('POST', '/api/user/api-keys', $token, ['name' => 'key']), [200, 201]);

    $status = $this->whileFailing('BEFORE DELETE ON api_key', fn (): int => $this->consoleResult([
      'command' => 'user:reset-password',
      '--email' => 'atomic-reset@local.test',
      '--password' => self::NEW_PASSWORD,
      '--no-interaction' => true,
    ])[0]);

    self::assertNotSame(0, $status);
    self::assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM api_key'));
    self::assertSame([200, 400], [$this->signIn('atomicreset', self::PASSWORD), $this->signIn('atomicreset', self::NEW_PASSWORD)]);
  }

  /**
   * @param \Closure(): int $action
   */
  private function whileFailing(string $moment, \Closure $action): int {
    $this->connection()->executeStatement("CREATE TRIGGER injected {$moment} BEGIN SELECT RAISE(ABORT, 'injected failure'); END");

    try {
      return $action();
    } finally {
      $this->connection()->executeStatement('DROP TRIGGER injected');
    }
  }

  private function signIn(string $username, string $password): int {
    return $this->sendJson('POST', '/api/auth/login', null, ['username' => $username, 'password' => $password]);
  }

  private function connection(): Connection {
    /** @var Connection */
    return static::getContainer()->get('doctrine.dbal.read_model_connection');
  }
}
