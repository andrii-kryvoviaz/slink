<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Collection;

use Slink\Collection\Application\Query\GetCollectionArchive\GetCollectionArchiveQuery;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;
use UI\Http\Rest\Response\CollectionArchiveResponse;

#[AsController]
#[Route(path: '/collection/{id}/download', name: 'download_collection', methods: ['GET'], priority: 1)]
#[IsGranted(GuestAccessVoter::GUEST_COLLECTION_SHARE_ALLOWED)]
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
