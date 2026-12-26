<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Image;

use Slink\Media\Application\Query\GetPublicContent\GetPublicContentQuery;
use Slink\Media\Domain\Enum\Rendition;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\MediaStreamResponse;

#[AsController]
#[Route(path: '/media/public/{id}/thumbnail', name: 'get_public_image_thumbnail', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
#[IsGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED)]
final readonly class GetPublicImageThumbnailController {
  use QueryTrait;

  public function __invoke(string $id, Request $request): MediaStreamResponse {
    return MediaStreamResponse::fromItem($this->ask(new GetPublicContentQuery($id, Rendition::Thumbnail)), $request);
  }
}
