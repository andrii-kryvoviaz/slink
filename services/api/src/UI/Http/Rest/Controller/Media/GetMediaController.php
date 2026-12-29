<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Media;

use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Media\Application\Query\GetMedia\GetMediaQuery;
use Slink\Shared\Application\Query\QueryTrait;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route('/media/{id}', name: 'get_media', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
final readonly class GetMediaController {
  use QueryTrait;

  public function __invoke(
    string $id,
    Audience $audience,
  ): ApiResponse {
    $media = $this->ask((new GetMediaQuery($id))->withContext(['audience' => $audience]));

    return ApiResponse::fromPayload($media);
  }
}
