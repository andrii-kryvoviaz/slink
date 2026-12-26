<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain\Factory;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Slink\User\Domain\Context\UserCreationContext;
use Slink\User\Domain\Enum\UserStatus;
use Slink\User\Domain\Factory\AdminUserFactory;
use Slink\User\Domain\Factory\UserFactory;
use Slink\User\Domain\Repository\UserStoreRepositoryInterface;
use Slink\User\Domain\Specification\UniqueDisplayNameSpecificationInterface;
use Slink\User\Domain\Specification\UniqueEmailSpecificationInterface;
use Slink\User\Domain\Specification\UniqueUsernameSpecificationInterface;
use Tests\Support\MemoryProvider;

final class AdminUserFactoryTest extends TestCase {
  #[Test]
  public function itCreatesAdminUserWithActiveStatus(): void {
    $factory = $this->createFactory('admin', 'admin@test.com', 'password123');

    $user = $factory->createAdminUser();

    $this->assertEquals(UserStatus::Active, $user->getStatus());
  }

  #[Test]
  public function itCreatesAdminUserWithCorrectUsername(): void {
    $factory = $this->createFactory('myadmin', 'admin@test.com', 'password123');

    $user = $factory->createAdminUser();

    $this->assertEquals('myadmin', $user->getUsername()?->toString());
  }

  #[Test]
  #[TestWith(['admin@test.com', 'password123', true, false], 'both set')]
  #[TestWith(['', 'password123', false, false], 'no email')]
  #[TestWith(['admin@test.com', '', false, true], 'no password')]
  public function itReportsWhetherTheConfigurationIsUsable(string $email, string $password, bool $valid, bool $missingPassword): void {
    $factory = $this->createFactory('admin', $email, $password);

    $this->assertSame($valid, $factory->hasValidConfiguration());
    $this->assertSame($missingPassword, $factory->isMissingPassword());
  }

  private function createFactory(string $username, string $email, string $password): AdminUserFactory {
    $uniqueEmailSpec = $this->createStub(UniqueEmailSpecificationInterface::class);
    $uniqueEmailSpec->method('isUnique')->willReturn(true);

    $uniqueUsernameSpec = $this->createStub(UniqueUsernameSpecificationInterface::class);
    $uniqueUsernameSpec->method('isUnique')->willReturn(true);

    $uniqueDisplayNameSpec = $this->createStub(UniqueDisplayNameSpecificationInterface::class);
    $uniqueDisplayNameSpec->method('isUnique')->willReturn(true);

    $configProvider = new MemoryProvider([
      'user.allowRegistration' => false,
      'user.approvalRequired' => false,
    ]);

    $userCreationContext = new UserCreationContext($uniqueEmailSpec, $uniqueUsernameSpec, $uniqueDisplayNameSpec);
    $userFactory = new UserFactory($configProvider, $userCreationContext);

    $userRepository = $this->createStub(UserStoreRepositoryInterface::class);
    $userRepository->method('getByUsername')->willReturn(null);

    return new AdminUserFactory($userFactory, $userRepository, $username, $email, $password);
  }
}
