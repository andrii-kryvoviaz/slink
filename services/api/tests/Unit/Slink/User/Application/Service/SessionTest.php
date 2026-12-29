<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\User\Application\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Persistence\TransactionInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Application\Service\Session;
use Slink\User\Domain\Contracts\AuthProviderInterface;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\Exception\InvalidCredentialsException;
use Slink\User\Domain\Exception\UserPendingApprovalException;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\User;

final class SessionTest extends TestCase {
  /**
   * @param class-string<\Throwable> $refusal
   */
  #[Test]
  #[TestWith([UserStatus::Banned, InvalidCredentialsException::class])]
  #[TestWith([UserStatus::Suspended, InvalidCredentialsException::class])]
  #[TestWith([UserStatus::Deleted, InvalidCredentialsException::class])]
  #[TestWith([UserStatus::Inactive, UserPendingApprovalException::class])]
  public function itIssuesNoTokensToARestrictedAccount(UserStatus $status, string $refusal): void {
    $user = $this->createStub(User::class);
    $user->method('getStatus')->willReturn($status);
    $user->method('getIdentifier')->willReturn(ID::generate()->toString());

    $provider = $this->createMock(AuthProviderInterface::class);
    $provider->expects($this->never())->method('generateTokenPair');

    $store = $this->createMock(UserStoreRepositoryInterface::class);
    $store->expects($this->never())->method('store');

    $this->expectException($refusal);

    new Session($store, $provider, $this->createStub(TransactionInterface::class))->open($user);
  }
}
