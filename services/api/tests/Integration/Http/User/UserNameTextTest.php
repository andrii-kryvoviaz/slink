<?php

declare(strict_types=1);

namespace Tests\Integration\Http\User;

use PHPUnit\Framework\Attributes\Test;
use Slink\User\Application\Command\CreateUser\CreateUserCommand;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\Exception\DisplayNameAlreadyExistException;
use Tests\Integration\Http\HttpTestCase;

final class UserNameTextTest extends HttpTestCase {
  #[Test]
  public function namesAreFoundAndReturnedAsTyped(): void {
    $this->commandBus()->handle(new CreateUserCommand(
      'owner@local.test',
      self::PASSWORD,
      "o'neil",
      'Tom & <b>"Jerry"</b> &lt;',
      UserStatus::Active,
    ));
    $this->login("o'neil", self::PASSWORD);

    self::assertSame(200, $this->apiRequest('GET', '/api/users/1?' . \http_build_query(['search' => 'Tom & <b>"']), $this->actor('admin')));

    /** @var list<array<string, mixed>> $users */
    $users = $this->responsePayload()['data'];
    self::assertCount(1, $users);
    self::assertSame("o'neil", $users[0]['username'] ?? null);
    self::assertSame('Tom & <b>"Jerry"</b> &lt;', $users[0]['displayName'] ?? null);
  }

  #[Test]
  public function displayNameWithAnApostropheCannotBeTakenTwice(): void {
    $this->createUserWithDisplayName('owner@local.test', 'owner', "Pat O'Neil");

    $this->expectException(DisplayNameAlreadyExistException::class);
    $this->createUserWithDisplayName('non-owner@local.test', 'nonowner', "Pat O'Neil");
  }
}
