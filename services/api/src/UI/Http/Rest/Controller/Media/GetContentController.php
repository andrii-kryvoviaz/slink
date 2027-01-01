<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Media;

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
#[Route(path: '/image/{id}.{ext}', name: 'get_image', methods: ['GET'], requirements: ['ext' => self::EXTENSION])]
#[Route(path: '/media/{id}.{ext}', name: 'get_media_content', methods: ['GET'], requirements: ['id' => Requirement::UUID, 'ext' => self::EXTENSION])]
final readonly class GetContentController {
  use CommandTrait;
  use QueryTrait;

  public const string EXTENSION = '[A-Za-z0-9]+';

  public function __invoke(
    #[MapQueryString] GetMediaContentQuery $query,
    string $id,
    string $ext,
    Request $request,
    #[CurrentUser] ?JwtUser $user = null,
  ): MediaStreamResponse {
    $item = $this->ask(
      $query
        ->withMediaId($id)
        ->withFormat($ext)
        ->withParameters($request->query->all())
        ->withUserId($user?->getIdentifier()),
    );

    $response = MediaStreamResponse::fromItem($item, $request);

    if ($response->countsAsView()) {
      $this->handle((new AddMediaViewCountCommand($id))->withContext([
        'userId' => $user?->getIdentifier(),
      ]));
    }

    return $response;
  }
}
