<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Bookmark;

use Slink\Bookmark\Application\Query\GetBookmarkStatus\GetBookmarkStatusQuery;
use Slink\Resource\Domain\Bookmarkable;
use Slink\Resource\Domain\Enum\Segment;
use Slink\Shared\Application\Query\QueryTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/{type}/{id}/bookmark/status', name: 'get_resource_bookmark_status', methods: ['GET'], requirements: ['type' => new EnumRequirement(Segment::class)])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class GetBookmarkStatusController {
  use QueryTrait;

  public function __invoke(
    #[CurrentUser] JwtUser $user,
    Bookmarkable $subject,
  ): ApiResponse {
    $query = new GetBookmarkStatusQuery($subject->resource()->id()->toString());
    $status = $this->ask($query->withContext(['userId' => $user->getIdentifier()]));

    return ApiResponse::fromPayload($status);
  }
}
