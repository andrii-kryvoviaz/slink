<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetCollectionContent;

use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Media\Domain\Enum\Rendition;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetCollectionContentHandler implements QueryHandlerInterface {
  public function __construct(
    private MediaRepositoryInterface $repository,
    private AuthorizationCheckerInterface $access,
    private MediaContentLoader $loader,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function __invoke(GetCollectionContentQuery $query): Item {
    $media = $this->repository->oneById($query->itemId);

    if (!$this->access->isGranted(ResourceAccess::View, $query->toAccessContext($media))) {
      throw new NotFoundException();
    }

    $payload = $this->loader->load(
      $media,
      Rendition::Preview->format(),
      Rendition::Preview->transforms(),
    );

    return Item::fromContent($payload->content, $payload->mimeType, CachePolicy::revocable());
  }
}
