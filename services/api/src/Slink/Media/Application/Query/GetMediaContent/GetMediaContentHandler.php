<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetMediaContent;

use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Share\Domain\Service\ShareUrlBuilderInterface;
use Slink\Share\Domain\ValueObject\ShareAccessContext;
use Slink\Shared\Application\Http\CachePolicy;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Application\Security\Viewer;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\Service\UrlSignatureInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetMediaContentHandler implements QueryHandlerInterface {
  public function __construct(
    private MediaRepositoryInterface $repository,
    private AuthorizationCheckerInterface $access,
    private ShareUrlBuilderInterface $shareUrlBuilder,
    private MediaContentLoader $loader,
    private UrlSignatureInterface $signature,
  ) {
  }

  /**
   * @throws NotFoundException
   */
  public function __invoke(GetMediaContentQuery $query): Item {
    $mediaId = (string) $query->getMediaId();
    $media = $this->repository->oneById($mediaId);

    $targetPath = $this->shareUrlBuilder->buildTargetPath(
      $mediaId,
      $media->getFileName(),
      $query->getWidth(),
      $query->getHeight(),
      $query->isCropped(),
      $query->getFormat(),
      $query->getFilter(),
    );

    $context = new ShareAccessContext($media->resource(), $targetPath);

    if (!$this->access->isGranted(ResourceAccess::Original, $context)) {
      throw new NotFoundException();
    }

    $isOwner = Viewer::fromIdentifier($query->getUserId())->owns($media);

    $transforms = $this->authorizedTransforms(
      $mediaId,
      $query->getTransformParams(),
      $query->getTransformSignature(),
      $isOwner,
    );

    $payload = $this->loader->load(
      $media,
      $query->getFormat(),
      $transforms,
    );

    $cachePolicy = CachePolicy::forImageAccess($isOwner);

    return Item::fromContent($payload->content, $payload->mimeType, $cachePolicy);
  }

  /**
   * @param array<string, mixed> $transforms
   * @return array<string, mixed>
   * @throws NotFoundException
   */
  private function authorizedTransforms(string $mediaId, array $transforms, ?string $signature, bool $isOwner): array {
    if ($isOwner) {
      return $transforms;
    }

    $signedPayload = array_filter(
      [
        'width' => $transforms['width'] ?? null,
        'height' => $transforms['height'] ?? null,
        'crop' => $transforms['crop'] ?? null,
        'filter' => $transforms['filter'] ?? null,
      ],
      static fn ($value): bool => $value !== null && $value !== false,
    );

    if ($signedPayload === []) {
      return $transforms;
    }

    if ($signature === null) {
      throw new NotFoundException();
    }

    if (!$this->signature->verify($mediaId, $signedPayload, $signature)) {
      throw new NotFoundException();
    }

    return $transforms;
  }
}
