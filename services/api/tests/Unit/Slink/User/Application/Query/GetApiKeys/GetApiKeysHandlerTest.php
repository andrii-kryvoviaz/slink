<?php

declare(strict_types=1);

namespace Unit\Slink\User\Application\Query\GetApiKeys;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Serializer\SerializerFactory;
use Slink\User\Application\Query\GetApiKeys\GetApiKeysHandler;
use Slink\User\Application\Query\GetApiKeys\GetApiKeysQuery;
use Slink\User\Domain\Repository\ApiKeyRepositoryInterface;
use Slink\User\Infrastructure\ReadModel\View\ApiKeyView;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class GetApiKeysHandlerTest extends TestCase {
  use ClockSensitiveTrait;

  private ApiKeyRepositoryInterface&MockObject $apiKeyRepository;
  private GetApiKeysHandler $handler;

  protected function setUp(): void {
    $this->apiKeyRepository = $this->createMock(ApiKeyRepositoryInterface::class);
    $this->handler = new GetApiKeysHandler($this->apiKeyRepository, SerializerFactory::create());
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
      'createdAt' => ['formattedDate' => '2026-01-02 03:04:05', 'timestamp' => $createdAt->getTimestamp()],
      'expiresAt' => null,
      'lastUsedAt' => null,
      'isExpired' => false,
    ]], $this->handler->__invoke(new GetApiKeysQuery($userId)));
  }

  public function testItReturnsTheExpiryAndTheLastUseInTheFormOfEveryDate(): void {
    static::mockTime('2026-03-04 05:06:07');
    $userId = ID::generate();
    $expiresAt = DateTime::fromString('2026-04-05 06:07:08');
    $apiKey = ApiKeyView::create('key-1', $userId->toString(), 'key-hash', 'Key 1', DateTime::now(), $expiresAt);
    $apiKey->updateLastUsed();
    $this->apiKeyRepository->expects($this->once())->method('findByUserId')->willReturn([$apiKey]);

    $row = $this->handler->__invoke(new GetApiKeysQuery($userId))[0];

    $this->assertIsArray($row);
    $this->assertSame(['formattedDate' => '2026-04-05 06:07:08', 'timestamp' => $expiresAt->getTimestamp()], $row['expiresAt']);
    $this->assertSame(['formattedDate' => '2026-03-04 05:06:07', 'timestamp' => DateTime::now()->getTimestamp()], $row['lastUsedAt']);
  }
}
