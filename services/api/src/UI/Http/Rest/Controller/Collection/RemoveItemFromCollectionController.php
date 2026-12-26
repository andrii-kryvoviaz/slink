<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Collection;

use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Feed\Application\Command\RemoveItems\RemoveItemsCommand;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\Feed\Domain\Exception\FeedAccessDeniedException;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/collection/{id}/items/{itemId}', name: 'remove_item_from_collection', methods: ['DELETE'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class RemoveItemFromCollectionController {
  use CommandTrait;

  public function __invoke(
    #[CurrentUser] JwtUser $user,
    string $id,
    string $itemId,
  ): ApiResponse {
    $command = new RemoveItemsCommand($id, [$itemId]);
    try {
      $this->handleSync($command->withContext(['userId' => $user->getIdentifier()]));
    } catch (FeedAccessDeniedException) {
      throw new CollectionAccessDeniedException();
    }

    return ApiResponse::empty();
  }
}
