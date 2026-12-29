<?php

declare(strict_types=1);

namespace Slink\Share\Domain\AccessRule;

use Slink\Share\Domain\Exception\ShareExpiredException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 20)]
final readonly class NotExpiredRule implements ShareAccessRule {
  public function supports(object $subject): bool {
    return $subject instanceof ExpirationAware;
  }

  public function allows(ExpirationAware $subject): bool {
    $expiresAt = $subject->getExpiresAt();

    if ($expiresAt === null) {
      return true;
    }

    if ($expiresAt->isAfter(DateTime::now())) {
      return true;
    }

    throw new ShareExpiredException();
  }
}
