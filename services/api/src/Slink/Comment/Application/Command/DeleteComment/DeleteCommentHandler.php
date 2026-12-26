<?php

declare(strict_types=1);

namespace Slink\Comment\Application\Command\DeleteComment;

use Slink\Comment\Domain\Repository\CommentStoreRepositoryInterface;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\Exception\NotFoundException;

final readonly class DeleteCommentHandler implements CommandHandlerInterface {
  public function __construct(
    private CommentStoreRepositoryInterface $commentStore,
    private ResourceRepositoryInterface $resourceRepository,
  ) {
  }

  public function __invoke(DeleteCommentCommand $command, string $commentId, string $resourceId, string $userId): void {
    $comment = $this->commentStore->get(ID::fromString($commentId));

    if (!$comment->belongsTo(ID::fromString($resourceId))) {
      throw new NotFoundException();
    }

    $viewerId = ID::fromString($userId);
    $resource = $this->resourceRepository->findById($resourceId);

    if (!$comment->isOwnedBy($viewerId) && !$resource?->isOwnedBy($viewerId)) {
      throw new ForbiddenException('You can only delete your own comments or comments on your images');
    }

    $comment->delete();

    $this->commentStore->store($comment);
  }
}
