<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Feed;

use Slink\Feed\Application\Command\MoveItem\MoveItemCommand;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/feeds/{feed}/items/{item}', name: 'move_feed_item', methods: ['PATCH'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class MoveFeedItemController {
  use CommandTrait;

  public function __invoke(
    #[CurrentUser] JwtUser $user,
    string $feed,
    string $item,
    #[MapRequestPayload] MoveFeedItemRequest $request,
  ): ApiResponse {
    $command = new MoveItemCommand($feed, $item, $request->before, $request->after);
    $this->handleSync($command->withContext(['userId' => $user->getIdentifier()]));

    return ApiResponse::empty();
  }
}
