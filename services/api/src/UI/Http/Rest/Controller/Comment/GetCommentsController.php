<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Comment;

use Slink\Comment\Application\Query\GetCommentsByResource\GetCommentsByResourceQuery;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Enum\Segment;
use Slink\Shared\Application\Query\QueryTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/{type}/{id}/comments', name: 'get_resource_comments', methods: ['GET'], requirements: ['type' => new EnumRequirement(Segment::class)])]
final class GetCommentsController {
  use QueryTrait;

  public function __invoke(
    Commentable $subject,
    Request $request,
    #[MapQueryParameter] int $page = 1,
    #[MapQueryParameter] int $limit = 20,
  ): ApiResponse {
    $query = new GetCommentsByResourceQuery($subject->resource()->id()->toString(), max(1, $page), min(100, max(1, $limit)));
    $result = $this->ask($query);

    return ApiResponse::collection($result, $request);
  }
}
