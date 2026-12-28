<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Tag;

use Slink\Resource\Domain\Enum\Segment;
use Slink\Resource\Domain\Taggable;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\Tag\Application\Query\GetImageTags\GetImageTagsQuery;
use Slink\User\Domain\Contracts\UserInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/{type}/{id}/tags', name: 'get_resource_tags', methods: ['GET'], requirements: ['type' => new EnumRequirement(Segment::class)])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class GetImageTagsController {
  use QueryTrait;

  public function __invoke(
    Request $request,
    Taggable $subject,
    #[CurrentUser] UserInterface $user
  ): ApiResponse {
    $query = new GetImageTagsQuery($subject->resource()->id()->toString());
    
    $tags = $this->ask($query->withContext([
      'userId' => $user->getIdentifier()
    ]));

    return ApiResponse::collection($tags, $request);
  }
}