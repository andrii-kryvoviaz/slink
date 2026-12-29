<?php

declare(strict_types=1);

namespace Slink\Comment\Application\Command\CreateComment;

use Slink\Comment\Domain\Comment;
use Slink\Comment\Domain\Repository\CommentStoreRepositoryInterface;
use Slink\Comment\Domain\ValueObject\CommentContent;
use Slink\Resource\Application\Guard\Capability;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class CreateCommentHandler implements CommandHandlerInterface {
  public function __construct(
    private CommentStoreRepositoryInterface $commentStore,
    private AuthorizationCheckerInterface $access,
    private Capability $capability,
  ) {
  }

  public function __invoke(CreateCommentCommand $command, string $resourceId, string $userId): ID {
    $resource = $this->capability->ensure($resourceId, Commentable::class);

    if (!$this->access->isGranted(ResourceAccess::View, $resource->toResource())) {
      throw new NotFoundException();
    }

    $commentId = ID::generate();
    $authorId = ID::fromString($userId);
    $referenced = $this->commentStore->referenced(ID::fromUnknown($command->getReferencedCommentId()));
    $content = CommentContent::fromString($command->getContent());

    $comment = Comment::create(
      $commentId,
      ID::fromString($resourceId),
      $authorId,
      $referenced,
      $content,
    );

    $this->commentStore->store($comment);

    return $commentId;
  }
}
