<?php

declare(strict_types=1);

namespace Slink\Share\Application\Service;

use Slink\Share\Domain\Exception\ShareExpiredException;
use Slink\Share\Domain\Exception\SharePasswordRequiredException;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Shared\Domain\Service\UrlSignatureInterface;

final readonly class ShareMatcher {
  public function __construct(
    private ShareRepositoryInterface $shareRepository,
    private ShareAccessGuard $accessGuard,
    private UrlSignatureInterface $signature,
  ) {}

  /**
   * @throws SharePasswordRequiredException
   * @throws ShareExpiredException
   */
  public function allows(string $resourceId, Variant $variant, ?string $signature): bool {
    if ($variant->extension === null || $variant->extension === '') {
      return false;
    }

    $parameters = $variant->parameters();
    $expected = null;

    if ($parameters !== []) {
      $expected = (string) $signature;

      if (!$this->signature->verify($resourceId, $parameters, $expected)) {
        return false;
      }
    }

    return $this->accessGuard->any(array_map(
      fn (ShareView $share): \Closure => fn (): bool => $this->accessGuard->allows($share),
      $this->candidates($resourceId, $variant->extension, $expected),
    ));
  }

  /**
   * @return ShareView[]
   */
  private function candidates(string $resourceId, string $extension, ?string $expected): array {
    return array_filter(
      $this->shareRepository->findAllByShareable($resourceId),
      fn (ShareView $share): bool => $share->isPublished()
        && $this->matches(TargetPath::fromString($share->getTargetPath()), $expected, $extension),
    );
  }

  private function matches(TargetPath $target, ?string $expected, ?string $extension): bool {
    if ($target->extension() !== $extension) {
      return false;
    }

    if ($expected === null) {
      return $target->isPlain();
    }

    $stored = $target->signature();

    return $stored !== null && hash_equals($expected, $stored);
  }
}
