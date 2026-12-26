<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Feed;

use Slink\Feed\Application\Query\GetFeedItems\GetFeedItemsQuery;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/feeds/{feed}/items', name: 'get_feed_items', methods: ['GET'])]
final readonly class GetFeedItemsController {
  use QueryTrait;

  public function __invoke(
    string                  $feed,
    #[MapQueryString] GetFeedItemsQuery $query,
    Request                 $request,
    #[CurrentUser] ?JwtUser $user = null,
  ): ApiResponse {
    $collection = $this->ask($query->withFeed($feed)->withContext([
      'userId' => $user?->getIdentifier(),
    ]));

    return ApiResponse::collection($collection, $request);
  }
}
