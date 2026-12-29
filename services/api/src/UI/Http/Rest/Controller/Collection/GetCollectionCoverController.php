<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Collection;

use Slink\Collection\Application\Query\GetCollectionCover\GetCollectionCoverQuery;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use UI\Http\Rest\Response\ContentResponse;

#[AsController]
#[Route(path: '/collections/{id}/cover', name: 'get_collection_cover', methods: ['GET'], priority: 1)]
final class GetCollectionCoverController {
  use QueryTrait;

  public function __invoke(
    string $id,
    Request $request,
    #[CurrentUser] ?JwtUser $user = null,
  ): ContentResponse {
    $query = new GetCollectionCoverQuery($id);

    $content = $this->ask($query->withContext([
      'userId' => $user?->getIdentifier(),
    ]));

    $response = ContentResponse::file(Item::fromContent($content, 'image/avif'));
    $response->setEtag(hash('xxh128', $content));
    $response->isNotModified($request);

    return $response;
  }
}
