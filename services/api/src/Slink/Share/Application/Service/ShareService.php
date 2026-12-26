<?php

declare(strict_types=1);

namespace Slink\Share\Application\Service;

use Slink\Share\Domain\Service\ShareFeatureHandlerInterface;
use Slink\Share\Domain\Service\ShareServiceInterface;
use Slink\Share\Domain\Share;
use Slink\Share\Domain\ValueObject\ShareContext;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

#[AsAlias(ShareServiceInterface::class)]
final readonly class ShareService implements ShareServiceInterface {
  /**
   * @param iterable<ShareFeatureHandlerInterface> $featureHandlers
   */
  public function __construct(
    #[Autowire('%env(ORIGIN)%')]
    private string $origin,
    #[AutowireIterator('share.feature_handler')]
    private iterable $featureHandlers,
    private ShareAdapterLocator $adapters,
  ) {}

  public function buildContext(): ShareContext {
    $context = new ShareContext();

    foreach ($this->featureHandlers as $handler) {
      if ($handler->supports($context)) {
        $context = $handler->enhance($context);
      }
    }

    return $context;
  }

  public function resolveUrl(ShareView|Share $share, bool $isAbsolute = true): string {
    $context = new ShareContext();
    $shortCode = $this->resolveShortCode($share, $context);
    $prefix = $this->adapters->get($share->getResourceType())->prefix();
    $origin = $isAbsolute ? rtrim($this->origin, '/') : '';
    $targetPath = ltrim((string) $share->getTargetPath(), '/');

    if ($shortCode === null) {
      return $isAbsolute
        ? "{$origin}/{$targetPath}"
        : $targetPath;
    }

    return $isAbsolute
      ? "{$origin}/{$prefix}/{$shortCode}"
      : "{$prefix}/{$shortCode}";
  }

  private function resolveShortCode(ShareView|Share $share, ShareContext $context): ?string {
    foreach ($this->featureHandlers as $handler) {
      if (!$handler->supports($context)) {
        continue;
      }

      return $share instanceof ShareView
        ? $share->getShortUrl()?->getShortCode()
        : $share->getShortCode();
    }

    return null;
  }
}
