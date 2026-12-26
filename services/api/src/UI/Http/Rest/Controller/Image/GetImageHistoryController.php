<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Image;

use Slink\Image\Application\Query\GetImageList\GetImageListQuery;
use Slink\Representation\Context\ImageContext;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route('/images/history', name: 'get_image_history', methods: ['GET'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class GetImageHistoryController {
  use QueryTrait;

  public function __invoke(
    #[MapQueryString] GetImageListQuery $query,
    Request $request,
    #[CurrentUser] JwtUser              $user,
  ): ApiResponse {
    $representationContext = new ImageContext(
      groups: ['public', 'private', 'tag', 'collection'],
      viewerUserId: $user->getIdentifier(),
    );

    $collection = $this->ask($query->withContext([
      'userId' => $user->getIdentifier(),
      'representationContext' => $representationContext,
    ]));

    return ApiResponse::collection($collection, $request);
  }
}