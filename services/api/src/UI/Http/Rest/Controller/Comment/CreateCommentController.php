<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Comment;

use Slink\Comment\Application\Command\CreateComment\CreateCommentCommand;
use Slink\Comment\Domain\Repository\CommentRepositoryInterface;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Enum\Segment;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\Shared\Application\Http\Item;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/{type}/{id}/comments', name: 'create_resource_comment', methods: ['POST'], requirements: ['type' => new EnumRequirement(Segment::class)])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class CreateCommentController {
  use CommandTrait;

  public function __construct(
    private CommentRepositoryInterface $commentRepository,
  ) {
  }

  public function __invoke(
    #[MapRequestPayload] CreateCommentCommand $command,
    #[CurrentUser] JwtUser $user,
    Commentable $subject,
  ): ApiResponse {
    $commentId = $this->handleSync($command->withContext([
      'resourceId' => $subject->resource()->id()->toString(),
      'userId' => $user->getIdentifier(),
    ]));

    $comment = $this->commentRepository->oneById($commentId->toString());

    return ApiResponse::one(Item::fromEntity($comment), ApiResponse::HTTP_CREATED);
  }
}
