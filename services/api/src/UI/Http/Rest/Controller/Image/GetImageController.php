<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Image;

use Slink\Media\Application\Command\AddMediaViewCount\AddMediaViewCountCommand;
use Slink\Media\Application\Query\GetMediaContent\GetMediaContentQuery;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use UI\Http\Rest\Response\MediaStreamResponse;

#[AsController]
#[Route(path: '/image/{id}.{ext}', name: 'get_image', methods: ['GET'])]
#[Route(path: '/media/{id}.{ext}', name: 'get_media_content', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
final readonly class GetImageController {
  use CommandTrait;
  use QueryTrait;

  public function __invoke(
    #[MapQueryString] GetMediaContentQuery $query,
    string $id,
    string $ext,
    Request $request,
    #[CurrentUser] ?JwtUser $user = null,
  ): MediaStreamResponse {
    $imageData = $this->ask(
      $query
        ->withMediaId($id)
        ->withFormat($ext)
        ->withUserId($user?->getIdentifier()),
    );

    $response = MediaStreamResponse::fromItem($imageData, $request);

    if ($response->countsAsView()) {
      $this->handle((new AddMediaViewCountCommand($id))->withContext([
        'userId' => $user?->getIdentifier(),
      ]));
    }

    return $response;
  }
}
