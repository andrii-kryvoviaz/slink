<?php

declare(strict_types=1);

namespace Tests\Integration\Http\User;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\AbstractLogger;
use Slink\User\Application\Command\SignIn\SignInCommand;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\LockFactory;
use Tests\Integration\Http\HttpTestCase;

final class UserLockTest extends HttpTestCase {
  #[Test]
  public function commandHoldsTheLockOfItsUserUntilTheReadModelIsCommitted(): void {
    $userId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $queries = $this->recordQueriesBeforeReleases();

    $this->commandBus()->handleSync(new SignInCommand('memberuser', self::PASSWORD));

    self::assertSame(['user.' . $userId], \array_keys($queries->getArrayCopy()));

    $before = $queries['user.' . $userId] ?? [];
    self::assertNotEmpty(\preg_grep('/^INSERT INTO "?refresh_token/', $before));
    self::assertSame('"COMMIT"', \end($before));
  }

  #[Test]
  #[TestWith(['memberuser'])]
  #[TestWith(['member@local.test'])]
  #[TestWith(['nobody'])]
  public function wrongPasswordTakesNoLock(string $username): void {
    $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $queries = $this->recordQueriesBeforeReleases();

    try {
      $this->commandBus()->handleSync(new SignInCommand($username, 'WrongPassword1!'));
      self::fail('A wrong password was accepted');
    } catch (InvalidCredentialsException) {
      self::assertCount(0, $queries);
    }
  }

  /**
   * @return \ArrayObject<string, list<string>>
   */
  private function recordQueriesBeforeReleases(): \ArrayObject {
    /** @var DebugDataHolder $holder */
    $holder = static::getContainer()->get('doctrine.debug_data_holder');
    $holder->reset();

    /** @var \ArrayObject<string, list<string>> $queries */
    $queries = new \ArrayObject();

    /** @var LockFactory $locks */
    $locks = static::getContainer()->get(LockFactory::class);
    $locks->setLogger(new class($holder, $queries) extends AbstractLogger {
      /**
       * @param \ArrayObject<string, list<string>> $queries
       */
      public function __construct(
        private readonly DebugDataHolder $holder,
        private readonly \ArrayObject $queries,
      ) {}

      /**
       * @param array<mixed> $context
       */
      public function log(mixed $level, string|\Stringable $message, array $context = []): void {
        $resource = $context['resource'] ?? null;

        if ($resource instanceof Key && \str_starts_with((string) $message, 'Successfully released')) {
          /** @var list<array{sql: string}> $executed */
          $executed = $this->holder->getData()['read_model'] ?? [];
          $this->queries[(string) $resource] = \array_column($executed, 'sql');
        }
      }
    });

    return $queries;
  }
}
