<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Console\Command\User;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Command\CommandBusInterface;
use Slink\Shared\Application\Command\CommandInterface;
use Slink\User\Application\Command\ResetPassword\ResetPasswordCommand as ResetPassword;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use UI\Console\Command\User\ResetPasswordCommand;

final class ResetPasswordCommandTest extends TestCase {
  private const string EMAIL = 'member@local.test';
  private const string PASSWORD = 'NewPassword123!';

  private function command(CommandBusInterface $bus): ResetPasswordCommand {
    $command = new ResetPasswordCommand();
    $command->setCommandBus($bus);
    (new Application())->addCommand($command);

    return $command;
  }

  #[Test]
  public function itSaysThatSessionsAndApiKeysWereRemoved(): void {
    $bus = $this->createMock(CommandBusInterface::class);
    $bus->expects(self::once())
      ->method('handleSync')
      ->with(self::callback(
        static fn (CommandInterface $command) => $command instanceof ResetPassword && $command->getEmail() === self::EMAIL,
      ));

    $tester = new CommandTester($this->command($bus));
    $exitCode = $tester->execute(['--email' => self::EMAIL, '--password' => self::PASSWORD]);

    self::assertSame(Command::SUCCESS, $exitCode);
    self::assertSame(
      'Password reset for member@local.test ✓ All sessions and API keys of this user were removed.',
      \trim($tester->getDisplay()),
    );
  }

  #[Test]
  public function itSaysNothingAboutRemovalWhenTheResetFails(): void {
    $bus = $this->createStub(CommandBusInterface::class);
    $bus->method('handleSync')->willThrowException(new \RuntimeException('User not found'));

    $tester = new CommandTester($this->command($bus));
    $exitCode = $tester->execute(['--email' => self::EMAIL, '--password' => self::PASSWORD]);

    self::assertSame(Command::FAILURE, $exitCode);
    self::assertSame('Error: User not found', \trim($tester->getDisplay()));
  }

  #[Test]
  public function itsDescriptionMentionsTheRemoval(): void {
    $command = $this->command($this->createStub(CommandBusInterface::class));

    self::assertStringContainsString('sessions and API keys', $command->getDescription());
  }
}
