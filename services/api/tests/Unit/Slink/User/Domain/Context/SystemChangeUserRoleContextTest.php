<?php

declare(strict_types=1);

namespace Unit\Slink\User\Domain\Context;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Domain\Context\SystemChangeUserRoleContext;
use Slink\User\Domain\Specification\UserRoleExistSpecificationInterface;

final class SystemChangeUserRoleContextTest extends TestCase {
  #[Test]
  public function itBypassesIsSameUserCheck(): void {
    $roleExistSpec = $this->createStub(UserRoleExistSpecificationInterface::class);
    $context = new SystemChangeUserRoleContext($roleExistSpec);

    $this->assertFalse($context->currentUserSpecification->isSameUser(ID::generate()));
  }
}
