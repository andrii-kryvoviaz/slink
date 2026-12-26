<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetMediaContent;

use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Share\Domain\ValueObject\ShareAccessContext;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Application\Security\Viewer;
use Slink\Shared\Domain\Exception\NotFoundException;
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
   */
  public function __invoke(GetMediaContentQuery $query): Item {
    $media = $this->repository->oneById((string) $query->getMediaId());
    $variant = $query->variant();
    $context = new ShareAccessContext($media->resource(), $variant, $query->getTransformSignature());

    if (!$this->access->isGranted(ResourceAccess::Original, $context)) {
      throw new NotFoundException();
    }

    $isOwner = Viewer::fromIdentifier($query->getUserId())->owns($media);

    return $this->loader->load($media, $variant, CachePolicy::forImageAccess($isOwner));
  }
}
