<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Media;

use Slink\Media\Application\Command\AddMediaViewCount\AddMediaViewCountCommand;
use Slink\Media\Application\Query\GetPublicContent\GetPublicContentQuery;
use Slink\Media\Domain\Enum\Rendition;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\MediaStreamResponse;

#[AsController]
#[Route(path: '/image/public/{id}.{ext}', name: 'get_public_image_content', methods: ['GET'], requirements: ['ext' => GetContentController::EXTENSION])]
#[Route(path: '/media/public/{id}.{ext}', name: 'get_public_media_content', methods: ['GET'], requirements: ['id' => Requirement::UUID, 'ext' => GetContentController::EXTENSION])]
#[IsGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED)]
final readonly class GetPublicContentController {
  use CommandTrait;
  use QueryTrait;

  public function __invoke(
    string $id,
    string $ext,
    Request $request,
    #[CurrentUser] ?JwtUser $user = null,
  ): MediaStreamResponse {
    $item = $this->ask(new GetPublicContentQuery($id, Rendition::Preview, $ext));

    $response = MediaStreamResponse::fromItem($item, $request);

    if ($response->countsAsView()) {
      $this->handle((new AddMediaViewCountCommand($id))->withContext([
        'userId' => $user?->getIdentifier(),
      ]));
    }

    return $response;
  }
}
