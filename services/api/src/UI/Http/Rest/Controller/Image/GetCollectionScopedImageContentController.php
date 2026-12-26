<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Image;

use Slink\Media\Application\Command\AddMediaViewCount\AddMediaViewCountCommand;
use Slink\Media\Application\Query\GetCollectionContent\GetCollectionContentQuery;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use UI\Http\Rest\Response\MediaStreamResponse;

#[AsController]
#[Route(
  path: '/image/collection/{collectionId}/items/{itemId}.{ext}',
  name: 'get_collection_scoped_image_content',
  methods: ['GET'],
  requirements: ['ext' => GetImageController::EXTENSION],
)]
#[Route(
  path: '/media/collection/{collectionId}/items/{itemId}.{ext}',
  name: 'get_collection_scoped_media_content',
  methods: ['GET'],
  requirements: ['collectionId' => Requirement::UUID, 'itemId' => Requirement::UUID, 'ext' => GetImageController::EXTENSION],
)]
final readonly class GetCollectionScopedImageContentController {
  use CommandTrait;
  use QueryTrait;

  public function __invoke(
    string $collectionId,
    string $itemId,
    string $ext,
    Request $request,
    #[CurrentUser] ?JwtUser $user = null,
  ): MediaStreamResponse {
    $imageData = $this->ask(new GetCollectionContentQuery($collectionId, $itemId));

    $response = MediaStreamResponse::fromItem($imageData, $request);

    if ($response->countsAsView()) {
      $this->handle((new AddMediaViewCountCommand($itemId))->withContext([
        'userId' => $user?->getIdentifier(),
      ]));
    }

    return $response;
  }
}
