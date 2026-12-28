<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Share;

use Slink\Resource\Domain\Enum\Segment;
use Slink\Resource\Domain\Shareable;
use Slink\Share\Application\Query\ListShares\ListSharesQuery;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/{type}/{id}/shares', name: 'list_resource_shares', methods: ['GET'], requirements: ['type' => new EnumRequirement(Segment::class)])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class ListResourceSharesController {
  use QueryTrait;

  public function __invoke(
    Shareable $subject,
    Request $request,
    #[MapQueryString] ?ListSharesQuery $query = null,
    #[CurrentUser] ?JwtUser $user = null,
  ): ApiResponse {
    $query ??= new ListSharesQuery();

    $collection = $this->ask($query->withContext([
      'userId' => $user?->getIdentifier(),
      'shareableId' => $subject->resource()->id()->toString(),
    ]));

    return ApiResponse::collection($collection, $request);
  }
}
