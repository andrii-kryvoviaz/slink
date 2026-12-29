<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Comment\Application\Command\UpdateComment;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Comment\Application\Command\UpdateComment\UpdateCommentCommand;
use Slink\Comment\Application\Command\UpdateComment\UpdateCommentHandler;
use Slink\Comment\Domain\Comment;
use Slink\Comment\Domain\Repository\CommentStoreRepositoryInterface;
use Slink\Comment\Domain\ValueObject\CommentContent;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\ValueObject\ID;

final class UpdateCommentHandlerTest extends TestCase {
  #[Test]
  public function itUpdatesCommentSuccessfully(): void {
    $commentId = ID::generate();
    $imageId = ID::generate();
    $userId = ID::generate();
    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);

    $comment = Comment::create(
      $commentId,
      $imageId,
      $userId,
      null,
      CommentContent::fromString('Original content'),
    );

    $commentStore->expects($this->once())
      ->method('get')
      ->with($this->callback(fn (ID $id) => $id->equals($commentId)))
      ->willReturn($comment);

    $commentStore->expects($this->once())
      ->method('store')
      ->with($this->callback(
        fn (Comment $stored) => $stored === $comment && $stored->getContent()->toString() === 'Updated content',
      ));

    $handler = new UpdateCommentHandler($commentStore);

    $command = new UpdateCommentCommand('Updated content');

    $handler($command, $commentId->toString(), $imageId->toString(), $userId->toString());

    $this->assertEquals('Updated content', $comment->getContent()->toString());
  }

  #[Test]
  public function itThrowsForbiddenExceptionWhenUserIsNotOwner(): void {
    $this->expectException(ForbiddenException::class);
    $this->expectExceptionMessage('You can only edit your own comments');

    $commentId = ID::generate();
    $imageId = ID::generate();
    $ownerId = ID::generate();
    $differentUserId = ID::generate();
    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);

    $comment = Comment::create(
      $commentId,
      $imageId,
      $ownerId,
      null,
      CommentContent::fromString('Original content'),
    );

    $commentStore->expects($this->once())
      ->method('get')
      ->willReturn($comment);

    $handler = new UpdateCommentHandler($commentStore);

    $command = new UpdateCommentCommand('Attempted update');

    $handler($command, $commentId->toString(), $imageId->toString(), $differentUserId->toString());
  }
}
