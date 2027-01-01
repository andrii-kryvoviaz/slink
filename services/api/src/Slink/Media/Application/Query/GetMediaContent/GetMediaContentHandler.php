<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetMediaContent;

use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Media\Domain\Exception\UnknownVariantException;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Share\Domain\ValueObject\ShareAccessContext;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\InvalidArgumentException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetMediaContentHandler implements QueryHandlerInterface {
  public function __construct(
    private MediaRepositoryInterface $repository,
    private AuthorizationCheckerInterface $access,
    private MediaContentLoader $loader,
  ) {
  }

  /**
   * @throws NotFoundException
   * @throws UnknownVariantException
   */
  public function __invoke(GetMediaContentQuery $query): Item {
    $media = $this->repository->oneById((string) $query->getMediaId());
    $isOwner = $media->isOwnedBy(ID::fromUnknown($query->getUserId()));
    $variant = $this->variant($media, $query, $isOwner);
    $context = new ShareAccessContext($media->resource(), $variant, $query->getTransformSignature());

    if (!$this->access->isGranted(ResourceAccess::Original, $context)) {
      throw new NotFoundException();
    }

    return $this->loader->load($media, $variant, CachePolicy::forMediaAccess($isOwner));
  }

  /**
   * @throws NotFoundException
   * @throws UnknownVariantException
   */
  private function variant(MediaView $media, GetMediaContentQuery $query, bool $isOwner): Variant {
    try {
      return $this->loader->read($media, $query->getFormat(), $query->getParameters());
    } catch (InvalidArgumentException $exception) {
      if (!$isOwner) {
        throw new NotFoundException();
      }

      throw new UnknownVariantException($exception->getMessage(), $exception->getProperty());
    }
  }
}
