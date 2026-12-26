<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Bookmark;

use Slink\Bookmark\Application\Query\GetBookmarkers\GetBookmarkersQuery;
use Slink\Resource\Domain\Bookmarkable;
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
#[Route(path: '/{type}/{id}/bookmarkers', name: 'get_resource_bookmarkers', methods: ['GET'], requirements: ['type' => 'media|collections'])]
#[Route(path: '/image/{id}/bookmarkers', name: 'get_image_bookmarkers', methods: ['GET'], defaults: ['type' => 'media'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class GetBookmarkersController {
  use QueryTrait;

  public function __invoke(
    #[MapQueryString] GetBookmarkersQuery $query,
    #[CurrentUser] JwtUser $user,
    Bookmarkable $subject,
    Request $request,
  ): ApiResponse {
    $bookmarkers = $this->ask(
      (new GetBookmarkersQuery(
        resourceId: $subject->resource()->id()->toString(),
        limit: $query->getLimit(),
        cursor: $query->getCursor()
      ))->withContext(['userId' => $user->getIdentifier()])
    );

    return ApiResponse::collection($bookmarkers, $request);
  }
}
