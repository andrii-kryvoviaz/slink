<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Media;

use Slink\Media\Application\Query\GetMedia\GetMediaQuery;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route('/media/{id}', name: 'get_media', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
final readonly class GetMediaController {
  use QueryTrait;

  public function __invoke(
    string $id,
    #[CurrentUser] ?JwtUser $user = null,
  ): ApiResponse {
    $media = $this->ask((new GetMediaQuery($id))->withContext([
      'userId' => $user?->getIdentifier(),
    ]));

    return ApiResponse::fromPayload($media);
  }
}
