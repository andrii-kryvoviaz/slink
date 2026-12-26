<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\User\Infrastructure\Auth;

use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Repository\UserRepositoryInterface;
use Slink\User\Infrastructure\Auth\TokenRevocation;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class TokenRevocationTest extends TestCase {
  #[Test]
  #[TestWith([7, 7, false])]
  #[TestWith([7, 8, true])]
  #[TestWith([7, '7', true])]
  #[TestWith([7, null, true])]
  #[TestWith([0, null, true])]
  #[TestWith([null, null, true])]
  #[TestWith([null, 0, true])]
  public function itAcceptsOnlyTheCurrentVersionOfAnActiveAccount(?int $current, mixed $version, bool $revoked): void {
    $users = $this->createStub(UserRepositoryInterface::class);
    $users->method('findTokenVersion')->willReturn($current);
    $revocation = new TokenRevocation(
      $users,
      $this->createStub(TokenStorageInterface::class),
      $this->createStub(JWTTokenManagerInterface::class),
    );

    $this->assertSame($revoked, $revocation->isRevoked(ID::generate()->toString(), $version));
  }
}
