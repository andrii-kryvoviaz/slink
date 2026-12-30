<?php

declare(strict_types=1);

namespace Slink\Share\Application\Service;

use Slink\Share\Domain\Exception\ShareExpiredException;
use Slink\Share\Domain\Exception\SharePasswordRequiredException;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\Service\PlayableMetaProviderInterface;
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
  public function allows(
    string $resourceId,
    Variant $variant,
    ?string $signature,
    ?PlayableMetaProviderInterface $playable = null,
  ): bool {
    if ($variant->extension === null || $variant->extension === '') {
      return false;
    }

    $expected = null;

    if ($variant->parameters !== []) {
      $expected = (string) $signature;

      if (!$this->signature->verify($resourceId, $variant->parameters, $expected)) {
        return false;
      }
    }

    return $this->admits($this->candidates($resourceId, $variant->extension, $expected, $playable));
  }

  /**
   * @throws SharePasswordRequiredException
   * @throws ShareExpiredException
   */
  public function opens(string $resourceId, PlayableMetaProviderInterface $playable): bool {
    return $this->admits(array_filter(
      $this->published($resourceId),
      function (ShareView $share) use ($playable): bool {
        $target = TargetPath::fromString($share->getTargetPath());

        return $target->isPlain() && $playable->plays($target->extension());
      },
    ));
  }

  /**
   * @param ShareView[] $shares
   *
   * @throws SharePasswordRequiredException
   * @throws ShareExpiredException
   */
  private function admits(array $shares): bool {
    return $this->accessGuard->any(array_map(
      fn (ShareView $share): \Closure => fn (): bool => $this->accessGuard->allows($share),
      $shares,
    ));
  }

  /**
   * @return ShareView[]
   */
  private function published(string $resourceId): array {
    return array_filter(
      $this->shareRepository->findAllByShareable($resourceId),
      fn (ShareView $share): bool => $share->isPublished(),
    );
  }

  /**
   * @return ShareView[]
   */
  private function candidates(
    string $resourceId,
    string $extension,
    ?string $expected,
    ?PlayableMetaProviderInterface $playable,
  ): array {
    return array_filter(
      $this->published($resourceId),
      fn (ShareView $share): bool => $this->matches(
        TargetPath::fromString($share->getTargetPath()),
        $expected,
        $extension,
        $playable,
      ),
    );
  }

  private function matches(
    TargetPath $target,
    ?string $expected,
    string $extension,
    ?PlayableMetaProviderInterface $playable,
  ): bool {
    if (!$this->covers($target->extension(), $extension, $playable)) {
      return false;
    }

    if ($expected === null) {
      return $target->isPlain();
    }

    $stored = $target->signature();

    return $stored !== null && hash_equals($expected, $stored);
  }

  private function covers(string $shared, string $requested, ?PlayableMetaProviderInterface $playable): bool {
    if ($shared === $requested) {
      return true;
    }

    if ($playable === null) {
      return false;
    }

    return $playable->plays($shared) && $playable->previews($requested);
  }
}
