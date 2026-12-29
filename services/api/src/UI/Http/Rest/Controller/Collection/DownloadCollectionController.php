<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Collection;

use Slink\Collection\Application\Query\GetCollectionArchive\GetCollectionArchiveQuery;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Shared\Application\Query\QueryTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use UI\Http\Rest\Response\ApiResponse;
use UI\Http\Rest\Response\CollectionArchiveResponse;

#[AsController]
#[Route(path: '/collections/{id}/download', name: 'download_collection', methods: ['GET'], priority: 1)]
final readonly class DownloadCollectionController {
  use QueryTrait;

  public function __invoke(string $id): Response {
    $archive = $this->ask(new GetCollectionArchiveQuery($id));

    if (!$archive instanceof PreparedCollectionArchive) {
      return ApiResponse::empty(Response::HTTP_NOT_FOUND);
    }

    return CollectionArchiveResponse::forArchive($archive);
  }
}
