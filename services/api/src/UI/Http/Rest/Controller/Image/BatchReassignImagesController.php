<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Image;

use Slink\Media\Application\Command\BatchReassignMedia\BatchReassignMediaCommand;
use Slink\Shared\Application\Batch\Outcome;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/media/batch', name: 'batch_reassign_media', methods: ['PUT'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class BatchReassignImagesController {
  use CommandTrait;

  public function __invoke(
    #[MapRequestPayload] BatchReassignMediaCommand $command,
    #[CurrentUser] JwtUser $user,
  ): ApiResponse {
    /** @var Outcome $outcome */
    $outcome = $this->handleSync($command->withContext([
      'userId' => $user->getIdentifier(),
    ]));

    return ApiResponse::fromPayload($outcome->toArray());
  }
}
