<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Media;

use Slink\Image\Application\Query\GetImageList\GetImageListQuery;
use Slink\Image\Application\Query\GetMediaList\GetMediaListQuery;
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
#[Route('/media', name: 'get_media_list', methods: ['GET'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class GetMediaListController {
  use QueryTrait;

  public function __invoke(
    #[MapQueryString] GetImageListQuery $query,
    Request                             $request,
    #[CurrentUser] JwtUser              $user,
  ): ApiResponse {
    $collection = $this->ask((new GetMediaListQuery($query))->withContext([
      'userId' => $user->getIdentifier(),
      'includeTags' => $request->query->getBoolean('includeTags'),
    ]));

    return ApiResponse::collection($collection, $request);
  }
}
