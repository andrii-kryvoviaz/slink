<?php

declare(strict_types=1);

namespace Slink\Share\Application\Service;

use Slink\Share\Domain\AccessRule\ShareAccessRule;
use Slink\Share\Domain\Exception\ShareExpiredException;
use Slink\Share\Domain\Exception\SharePasswordRequiredException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class ShareAccessGuard {
  /**
   * @param iterable<ShareAccessRule> $rules
   */
  public function __construct(
    #[AutowireIterator('slink.share.access_rule')]
    private iterable $rules,
  ) {}

  public function allows(object $subject): bool {
    foreach ($this->rules as $rule) {
      if (!$rule->supports($subject)) {
        continue;
      }

      if (!$rule->allows($subject)) {
        return false;
      }
    }

    return true;
  }

  /**
   * @param iterable<\Closure(): bool> $doors
   *
   * @throws SharePasswordRequiredException
   * @throws ShareExpiredException
   */
  public function any(iterable $doors): bool {
    $locked = null;
    $expired = null;

    foreach ($doors as $door) {
      try {
        if ($door()) {
          return true;
        }
      } catch (SharePasswordRequiredException $exception) {
        $locked ??= $exception;
      } catch (ShareExpiredException $exception) {
        $expired ??= $exception;
      }
    }

    if ($locked !== null) {
      throw $locked;
    }

    if ($expired !== null) {
      throw $expired;
    }

    return false;
  }
}
