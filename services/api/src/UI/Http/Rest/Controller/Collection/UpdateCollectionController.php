<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Collection;

use Slink\Collection\Application\Command\UpdateCollection\UpdateCollectionCommand;
use Slink\Collection\Application\Query\GetCollection\GetCollectionQuery;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/collections/{id}', name: 'update_collection', methods: ['PATCH'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class UpdateCollectionController {
  use CommandTrait;
  use QueryTrait;

  public function __invoke(
    #[CurrentUser] JwtUser $user,
    #[MapRequestPayload] UpdateCollectionCommand $command,
    Audience $audience,
  ): ApiResponse {
    $this->handleSync($command->withContext(['userId' => $user->getIdentifier()]));

    $query = new GetCollectionQuery($command->getId());
    $collection = $this->ask($query->withContext(['audience' => $audience]));

    return ApiResponse::one($collection);
  }
}
