<?php

declare(strict_types=1);

namespace Unit\Slink\User\Application\Command\RevokeApiKey;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Command\RevokeApiKey\RevokeApiKeyCommand;
use Slink\User\Application\Command\RevokeApiKey\RevokeApiKeyHandler;
use Slink\User\Domain\Exception\ApiKeyNotFoundException;
use Slink\User\Domain\Repository\ApiKeyRepositoryInterface;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\User;
use Slink\User\Infrastructure\ReadModel\View\ApiKeyView;

final class RevokeApiKeyHandlerTest extends TestCase {
  private const string KEY_ID = 'key-123';

  private UserStoreRepositoryInterface&MockObject $userRepository;

  protected function setUp(): void {
    $this->userRepository = $this->createMock(UserStoreRepositoryInterface::class);
  }

  public function testItRevokesApiKeySuccessfully(): void {
    $userId = ID::generate()->toString();
    $handler = $this->createHandler($this->createKey($userId));

    $user = $this->createMock(User::class);

    $this->userRepository
      ->expects($this->once())
      ->method('get')
      ->with(ID::fromString($userId))
      ->willReturn($user);

    $user
      ->expects($this->once())
      ->method('revokeApiKey')
      ->with(self::KEY_ID);

    $this->userRepository
      ->expects($this->once())
      ->method('store')
      ->with($user);

    $handler->__invoke(new RevokeApiKeyCommand(self::KEY_ID), $userId);
  }

  public function testItRejectsApiKeyOwnedByAnotherUser(): void {
    $handler = $this->createHandler($this->createKey(ID::generate()->toString()));

    $this->userRepository
      ->expects($this->never())
      ->method('store');

    $this->expectException(ApiKeyNotFoundException::class);

    $handler->__invoke(new RevokeApiKeyCommand(self::KEY_ID), ID::generate()->toString());
  }

  public function testItRejectsMissingApiKey(): void {
    $handler = $this->createHandler(null);

    $this->userRepository
      ->expects($this->never())
      ->method('store');

    $this->expectException(ApiKeyNotFoundException::class);

    $handler->__invoke(new RevokeApiKeyCommand(self::KEY_ID), ID::generate()->toString());
  }

  private function createHandler(?ApiKeyView $key): RevokeApiKeyHandler {
    $apiKeyRepository = $this->createStub(ApiKeyRepositoryInterface::class);
    $apiKeyRepository->method('findById')->willReturn($key);

    return new RevokeApiKeyHandler($this->userRepository, $apiKeyRepository);
  }

  private function createKey(string $userId): ApiKeyView {
    return ApiKeyView::create(self::KEY_ID, $userId, 'hash', 'Test Key', DateTime::now());
  }
}
