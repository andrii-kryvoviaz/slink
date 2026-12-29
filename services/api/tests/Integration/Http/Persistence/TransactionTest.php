<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\ORM\EntityManagerInterface;
use Pdo\Sqlite;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Infrastructure\Persistence\Doctrine\Transaction;
use Slink\User\Infrastructure\ReadModel\View\RefreshTokenView;
use Tests\Integration\Http\HttpTestCase;

final class TransactionTest extends HttpTestCase {
  private const string TOKEN = 'token-of-the-member';

  private string $memberId = '';

  protected function setUp(): void {
    parent::setUp();

    $this->memberId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $this->connection()->executeStatement('UPDATE "user" SET token_version = 0');
  }

  private function entityManager(): EntityManagerInterface {
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

    return $entityManager;
  }

  private function connection(): Connection {
    return $this->entityManager()->getConnection();
  }

  private function native(): Sqlite {
    $native = $this->connection()->getNativeConnection();
    self::assertInstanceOf(Sqlite::class, $native);

    return $native;
  }

  private function transaction(): Transaction {
    return new Transaction($this->entityManager());
  }

  private function mode(): mixed {
    return $this->native()->getAttribute(Sqlite::ATTR_TRANSACTION_MODE);
  }

  /**
   * @param callable(): mixed $work
   */
  private function failureOf(callable $work): ?\Throwable {
    try {
      $this->transaction()->run($work);
    } catch (\Throwable $failure) {
      return $failure;
    }

    return null;
  }

  private function path(): string {
    $path = $this->connection()->getParams()['path'] ?? null;
    self::assertIsString($path);

    return $path;
  }

  private function version(): int {
    return (int) $this->connection()->fetchOne('SELECT token_version FROM "user" WHERE uuid = ?', [$this->memberId]);
  }

  private function increment(int $version): void {
    $this->connection()->executeStatement('UPDATE "user" SET token_version = ? WHERE uuid = ?', [$version + 1, $this->memberId]);
  }

  private function addToken(): void {
    $this->entityManager()->persist(new RefreshTokenView($this->memberId, self::TOKEN, DateTime::fromTimeStamp(\time() + 3600)));
  }

  private function tokens(): int {
    return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM refresh_token');
  }

  /**
   * @return resource
   */
  private function incrementingProcess(int $held): mixed {
    $process = \proc_open([\PHP_BINARY, '-r', <<<'PHP'
      $database = new PDO('sqlite:' . $argv[1]);
      if ($argv[2] === '0') {
        echo 'ready';
      }
      $database->exec('BEGIN IMMEDIATE');
      $database->exec('UPDATE "user" SET token_version = token_version + 1');
      if ($argv[2] !== '0') {
        echo 'ready';
      }
      usleep((int) $argv[2]);
      $database->exec('COMMIT');
      PHP, $this->path(), (string) $held], [1 => ['pipe', 'w']], $pipes);
    self::assertIsResource($process);
    self::assertSame('ready', \fread($pipes[1], 5));

    return $process;
  }

  #[Test]
  public function aReadThenWriteWaitsForACommitThatIsUnderWayAndCountsIt(): void {
    $process = $this->incrementingProcess(300_000);

    $this->transaction()->run(fn () => $this->increment($this->version()));

    self::assertSame(0, \proc_close($process));
    self::assertSame(2, $this->version());
  }

  #[Test]
  public function anotherWriterWaitsUntilAReadThenWriteIsCommitted(): void {
    $process = $this->transaction()->run(function (): mixed {
      $version = $this->version();
      $process = $this->incrementingProcess(0);
      \usleep(300_000);

      self::assertTrue(\proc_get_status($process)['running']);
      $this->increment($version);

      return $process;
    });

    self::assertSame(0, \proc_close($process));
    self::assertSame(2, $this->version());
  }

  #[Test]
  public function theWorkIsWrittenBeforeRunReturns(): void {
    $result = $this->transaction()->run(function (): string {
      $this->addToken();

      return 'done';
    });

    self::assertSame('done', $result);
    self::assertFalse($this->connection()->isTransactionActive());
    self::assertSame(1, $this->tokens());
  }

  #[Test]
  public function aFailureRollsBackEverythingAndLeavesNothingForTheNextFlush(): void {
    $refusal = new \DomainException('refused');

    self::assertSame($refusal, $this->failureOf(function () use ($refusal): void {
      $this->increment($this->version());
      $this->addToken();

      throw $refusal;
    }));
    self::assertFalse($this->connection()->isTransactionActive());
    $this->entityManager()->flush();
    self::assertSame(0, $this->version());
    self::assertSame(0, $this->tokens());
  }

  #[Test]
  public function aFailureAfterANestedRunRollsBackBoth(): void {
    $written = null;

    self::assertInstanceOf(\DomainException::class, $this->failureOf(function () use (&$written): void {
      $this->transaction()->run($this->addToken(...));
      $written = $this->tokens();

      throw new \DomainException('refused');
    }));
    self::assertSame(1, $written);
    self::assertSame(0, $this->tokens());
  }

  #[Test]
  #[TestWith([Sqlite::TRANSACTION_MODE_DEFERRED])]
  #[TestWith([Sqlite::TRANSACTION_MODE_IMMEDIATE])]
  public function theModeOfTheConnectionIsKept(int $mode): void {
    $this->native()->setAttribute(Sqlite::ATTR_TRANSACTION_MODE, $mode);

    $this->transaction()->run(fn () => $this->transaction()->run($this->addToken(...)));
    self::assertSame($mode, $this->mode());

    self::assertInstanceOf(\DomainException::class, $this->failureOf(static fn () => throw new \DomainException('refused')));
    self::assertSame($mode, $this->mode());
  }

  #[Test]
  public function aLockThatIsNeverReleasedLeavesTheConnectionUsable(): void {
    $other = new \PDO('sqlite:' . $this->path());
    $other->exec('BEGIN IMMEDIATE');
    $this->native()->setAttribute(\PDO::ATTR_TIMEOUT, 0);
    $reached = false;

    self::assertInstanceOf(LockWaitTimeoutException::class, $this->failureOf(function () use (&$reached): void {
      $reached = true;
    }));
    $other->exec('ROLLBACK');

    self::assertFalse($reached);
    self::assertFalse($this->connection()->isTransactionActive());
    $this->transaction()->run($this->addToken(...));
    self::assertSame(1, $this->tokens());
  }
}
