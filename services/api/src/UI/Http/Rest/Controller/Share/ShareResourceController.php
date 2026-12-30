<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Share;

use Slink\Media\Application\Service\MediaContentLoader;
use Slink\Media\Domain\Format\KnownFormats;
use Slink\Media\Domain\Media;
use Slink\Resource\Domain\Enum\Segment;
use Slink\Resource\Domain\Shareable;
use Slink\Share\Application\Command\CreateShare\CreateShareCommand;
use Slink\Share\Application\Command\CreateShare\CreateShareResult;
use Slink\Share\Domain\Service\ShareServiceInterface;
use Slink\Share\Domain\Service\ShareUrlBuilderInterface;
use Slink\Share\Domain\ValueObject\ShareParams;
use Slink\Share\Domain\ValueObject\ShareResponse;
use Slink\Share\Domain\ValueObject\Variant;
use Slink\Shared\Application\Command\CommandTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use UI\Http\Rest\Controller\Media\ShareMediaRequest;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/{type}/{id}/shares', name: 'create_resource_share', methods: ['POST'], requirements: ['type' => new EnumRequirement(Segment::class)])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class ShareResourceController {
  use CommandTrait;

  public function __construct(
    private ShareUrlBuilderInterface $shareUrlBuilder,
    private ShareServiceInterface $shareService,
    private NormalizerInterface $normalizer,
    private KnownFormats $formats,
    private MediaContentLoader $loader,
  ) {
  }

  public function __invoke(
    Shareable $subject,
    Request $request,
    #[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] ?ShareMediaRequest $share = null,
  ): ApiResponse {
    if ($subject instanceof Media) {
      $params = $this->mediaParams($subject, $share?->format, $request->query->all());
    } else {
      $params = ShareParams::fromShareable($subject->resource()->id());
    }

    /** @var CreateShareResult $result */
    $result = $this->handleSync(new CreateShareCommand($params));

    $response = ShareResponse::fromShare(
      $result->getShare(),
      $this->shareService->resolveUrl($result->getShare()),
      $result->wasCreated(),
    );

    return new ApiResponse(
      $this->normalizer->normalize($response->toPayload()),
      $result->wasCreated() ? Response::HTTP_CREATED : Response::HTTP_OK
    );
  }

  /**
   * @param array<int|string, mixed> $query
   */
  private function mediaParams(Media $media, ?string $format, array $query): ShareParams {
    $id = $media->resource()->id();
    $variant = new Variant();

    if ($query !== []) {
      $variant = $this->loader->variant($this->formats->ofMime($media->getMetadata()->getMimeType()), $format, $query);
    }

    $targetPath = $this->shareUrlBuilder->buildTargetPath(
      $id->toString(),
      $media->getAttributes()->getFileName(),
      $variant,
    );

    return ShareParams::withTargetPath($id, $targetPath);
  }
}
