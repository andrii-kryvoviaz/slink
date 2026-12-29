<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Feed;

use Slink\Feed\Application\Command\RenameGroup\RenameGroupCommand;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/feeds/{groupId}', name: 'rename_feed_group', methods: ['PATCH'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class RenameGroupController {
  use CommandTrait;

  public function __invoke(
    #[CurrentUser] JwtUser $user,
    #[MapRequestPayload] RenameGroupCommand $command,
  ): ApiResponse {
    $this->handleSync($command->withContext(['userId' => $user->getIdentifier()]));

    return ApiResponse::empty();
  }
}
