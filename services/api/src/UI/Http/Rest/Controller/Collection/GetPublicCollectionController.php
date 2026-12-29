<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Collection;

use Slink\Collection\Application\Query\GetCollection\GetCollectionQuery;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Shared\Application\Query\QueryTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/collections/{id}', name: 'get_shared_collection', methods: ['GET'], priority: -1)]
final readonly class GetPublicCollectionController {
  use QueryTrait;

  public function __invoke(
    string $id,
    Audience $audience,
  ): ApiResponse {
    $query = new GetCollectionQuery($id);
    $collection = $this->ask($query->withContext(['audience' => $audience]));

    if ($collection === null) {
      return ApiResponse::empty(Response::HTTP_NOT_FOUND);
    }

    return ApiResponse::one($collection);
  }
}
