<?php

namespace Unit\Slink\User\Domain\ValueObject\Auth;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\User\Domain\Exception\InvalidRefreshToken;
use Slink\User\Domain\ValueObject\Auth\HashedRefreshToken;

final class HashedRefreshTokenTest extends TestCase {
  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itEncodes(): void {
    $expiresAt = time() + 3600;
    $token = sprintf('%s.%s', Uuid::uuid4(), $expiresAt);

    $hashedRefreshToken = HashedRefreshToken::encode($token);

    $this->assertSame(hash('sha256', $token), $hashedRefreshToken->toString());
    $this->assertSame($expiresAt, $hashedRefreshToken->getExpiresAt()->getTimestamp());
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  #[DataProvider('provideInvalidRefreshToken')]
  public function itThrowsExceptionForInvalidRefreshToken(string $invalidRefreshToken): void {
    $this->expectException(InvalidRefreshToken::class);

    HashedRefreshToken::encode($invalidRefreshToken);
  }

  /**
   * @return array<int, array<int, string>>
   */
  public static function provideInvalidRefreshToken(): array {
    $validUuid = Uuid::uuid4();
    return [
      ['invalidRefreshToken'],
      [$validUuid . '.' . time()],
      [$validUuid . '.invalidExpiresAt'],
    ];
  }

  /**
   * @throws DateTimeException
   */
  #[Test]
  public function itChecksIfExpired(): void {
    $hashedRefreshToken = $this->createValidHashedRefreshToken();
    $this->assertFalse($hashedRefreshToken->isExpired());

    $expiredRefreshToken = HashedRefreshToken::createFromHashed('hashed', DateTime::fromTimeStamp(time() - 3600)->toString());
    $this->assertTrue($expiredRefreshToken->isExpired());
  }

  /**
   * @throws DateTimeException
   */
  private function createValidHashedRefreshToken(): HashedRefreshToken {
    $validRefreshToken = sprintf('%s.%s', Uuid::uuid4(), time() + 3600);
    return HashedRefreshToken::encode($validRefreshToken);
  }
}
