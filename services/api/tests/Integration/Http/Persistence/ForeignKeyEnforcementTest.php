<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-2140')]
final class ForeignKeyEnforcementTest extends HttpTestCase {
  private const string COMMENT = '11111111-1111-4111-8111-111111111111';
  private const string MISSING = '55555555-5555-4555-8555-555555555555';

  #[Test]
  public function theConnectionOfAnHttpRequestEnforcesForeignKeys(): void {
    $this->createUser('member@local.test', 'memberuser', self::PASSWORD);
    $this->connection()->close();

    $this->login('memberuser', self::PASSWORD);

    self::assertEquals(1, $this->connection()->fetchOne('PRAGMA foreign_keys'));
  }

  #[Test]
  public function theConnectionOfAConsoleCommandEnforcesForeignKeys(): void {
    $this->useEnv([]);

    $output = $this->console(['command' => 'dbal:run-sql', 'sql' => 'SELECT foreign_keys FROM pragma_foreign_keys', '--verbose' => true]);

    self::assertMatchesRegularExpression('/^\s*1\s*$/m', $output);
  }

  #[Test]
  public function aCommentForAMissingImageIsRefused(): void {
    $userId = $this->createUser('member@local.test', 'memberuser', self::PASSWORD);

    $this->expectException(ForeignKeyConstraintViolationException::class);

    $this->connection()->insert('comment', [
      'uuid' => self::COMMENT,
      'resource_id' => self::MISSING,
      'user_id' => $userId,
      'content' => 'comment on nothing',
      'created_at' => '2025-01-01 00:00:00',
    ]);
  }

  private function connection(): Connection {
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

    return $entityManager->getConnection();
  }

  /**
   * @param array<string, string|bool> $command
   */
  private function console(array $command): string {
    self::assertNotNull(self::$kernel);
    $application = new Application(self::$kernel);
    $application->setAutoExit(false);
    $output = new BufferedOutput();

    $status = $application->run(new ArrayInput($command), $output);
    $text = $output->fetch();
    self::assertSame(0, $status, $text);

    return $text;
  }
}
