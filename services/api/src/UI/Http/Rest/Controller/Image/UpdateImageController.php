<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Image;

use Slink\Media\Application\Command\UpdateMedia\UpdateMediaCommand;
use Slink\Shared\Application\Command\CommandTrait;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/media/{id}', name: 'update_media', methods: ['PATCH'], requirements: ['id' => Requirement::UUID])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class UpdateImageController {
  use CommandTrait;
  
  public function __invoke(
    #[MapRequestPayload] UpdateMediaCommand $command,
    string $id
  ): ApiResponse {
    $this->handle($command->withContext([
      'id' => $id,
    ]));
    
    return ApiResponse::empty();
  }
}