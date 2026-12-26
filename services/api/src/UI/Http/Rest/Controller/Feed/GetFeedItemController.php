<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Feed;

use Slink\Feed\Application\Query\GetFeedItem\GetFeedItemQuery;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/feeds/{feedId}/items/{resourceId}', name: 'get_feed_item', methods: ['GET'])]
final readonly class GetFeedItemController {
  use QueryTrait;

  public function __invoke(
    string $feedId,
    string $resourceId,
    #[CurrentUser] ?JwtUser $user = null,
  ): ApiResponse {
    $item = $this->ask((new GetFeedItemQuery($feedId, $resourceId))->withContext([
      'userId' => $user?->getIdentifier(),
    ]));

    return ApiResponse::fromPayload($item);
  }
}
