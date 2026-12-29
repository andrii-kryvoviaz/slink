<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Comment;

use Slink\Comment\Application\Command\DeleteComment\DeleteCommentCommand;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Enum\Segment;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/{type}/{id}/comments/{comment}', name: 'delete_resource_comment', methods: ['DELETE'], requirements: ['type' => new EnumRequirement(Segment::class)])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class DeleteCommentController {
  use CommandTrait;

  public function __invoke(
    #[CurrentUser] JwtUser $user,
    Commentable $subject,
    string $comment,
  ): ApiResponse {
    $command = new DeleteCommentCommand();
    $this->handle($command->withContext([
      'commentId' => $comment,
      'resourceId' => $subject->resource()->id()->toString(),
      'userId' => $user->getIdentifier(),
    ]));

    return ApiResponse::empty();
  }
}
