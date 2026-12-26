<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Admin\Image;

use Slink\Media\Application\Command\UpdateMedia\UpdateMediaCommand;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\User\Domain\Enum\UserRole;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/admin/image/{id}', name: 'admin_update_image', methods: ['PATCH'])]
#[IsGranted(UserRole::Admin->value)]
final readonly class UpdateImageController {
  use CommandTrait;

  public function __invoke(
    #[MapRequestPayload] UpdateMediaCommand $command,
    string $id
  ): ApiResponse {
    $this->handle($command->withContext([
      'id' => $id,
      'right' => ResourceAccess::Moderate,
    ]));

    return ApiResponse::empty();
  }
}
