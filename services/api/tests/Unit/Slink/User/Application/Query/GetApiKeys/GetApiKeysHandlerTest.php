<?php

declare(strict_types=1);

namespace Unit\Slink\User\Application\Query\GetApiKeys;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Query\GetApiKeys\GetApiKeysHandler;
use Slink\User\Application\Query\GetApiKeys\GetApiKeysQuery;
use Slink\User\Domain\Repository\ApiKeyRepositoryInterface;
use Slink\User\Infrastructure\ReadModel\View\ApiKeyView;

final class GetApiKeysHandlerTest extends TestCase {
  private ApiKeyRepositoryInterface&MockObject $apiKeyRepository;
  private GetApiKeysHandler $handler;

  protected function setUp(): void {
    $this->apiKeyRepository = $this->createMock(ApiKeyRepositoryInterface::class);
    $this->handler = new GetApiKeysHandler($this->apiKeyRepository);
  }

  public function testItReturnsApiKeysForUserWithoutTheKeyHash(): void {
    $userId = ID::generate();
    $createdAt = DateTime::fromString('2026-01-02 03:04:05');

    $this->apiKeyRepository
      ->expects($this->once())
      ->method('findByUserId')
      ->with($userId)
      ->willReturn([ApiKeyView::create('key-1', $userId->toString(), 'key-hash', 'Key 1', $createdAt)]);

    $this->assertSame([[
      'id' => 'key-1',
      'name' => 'Key 1',
      'createdAt' => $createdAt->toString(),
      'expiresAt' => null,
      'lastUsedAt' => null,
      'isExpired' => false,
    ]], $this->handler->__invoke(new GetApiKeysQuery($userId)));
  }
}
