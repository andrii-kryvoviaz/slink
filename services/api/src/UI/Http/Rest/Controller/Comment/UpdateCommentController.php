<?php

declare(strict_types=1);

namespace UI\Http\Rest\Controller\Comment;

use Slink\Comment\Application\Command\UpdateComment\UpdateCommentCommand;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Enum\Segment;
use Slink\Shared\Application\Command\CommandTrait;
use Slink\User\Infrastructure\Auth\JwtUser;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use UI\Http\Rest\Response\ApiResponse;

#[AsController]
#[Route(path: '/{type}/{id}/comments/{comment}', name: 'update_resource_comment', methods: ['PATCH'], requirements: ['type' => new EnumRequirement(Segment::class)])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final readonly class UpdateCommentController {
  use CommandTrait;

  public function __invoke(
    #[MapRequestPayload] UpdateCommentCommand $command,
    #[CurrentUser] JwtUser $user,
    Commentable $subject,
    string $comment,
  ): ApiResponse {
    $this->handle($command->withContext([
      'commentId' => $comment,
      'resourceId' => $subject->resource()->id()->toString(),
      'userId' => $user->getIdentifier(),
    ]));

    return ApiResponse::empty();
  }
}
