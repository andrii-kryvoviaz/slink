<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Collection;

use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Feed\Application\Command\AddItems\AddItemsCommand;
use Slink\Feed\Application\Service\Outcome;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\Feed\Domain\Exception\FeedAccessDeniedException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/collection/{id}/items/{itemId}', name: 'add_item_to_collection', methods: ['POST'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class AddItemToCollectionController {
  use CommandTrait;

  public function __invoke(
    #[CurrentUser] JwtUser $user,
    string $id,
    string $itemId,
  ): ApiResponse {
    $command = new AddItemsCommand($id, [$itemId]);
    try {
      /** @var Outcome $outcome */
      $outcome = $this->handleSync($command->withContext(['userId' => $user->getIdentifier()]));
    } catch (FeedAccessDeniedException) {
      throw new CollectionAccessDeniedException();
    }

    if ($outcome->toArray()['failed'] !== []) {
      throw new NotFoundException();
    }

    return ApiResponse::empty(ApiResponse::HTTP_CREATED);
  }
}
