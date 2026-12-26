<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Image;

use Slink\Media\Application\Command\DeleteMedia\DeleteMediaCommand;
use Slink\Shared\Application\Command\CommandTrait;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/image/{id}', name: 'delete_image', methods: ['DELETE'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class DeleteImageController {
  use CommandTrait;
  
  public function __invoke(
    #[MapRequestPayload] DeleteMediaCommand $command,
    string $id,
  ): ApiResponse {
    $this->handle($command->withContext([
      'id' => $id,
    ]));
    
    return ApiResponse::empty();
  }
}