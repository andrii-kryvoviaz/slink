<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Comment\Application\Command\DeleteComment;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Comment\Application\Command\DeleteComment\DeleteCommentCommand;
use Slink\Comment\Application\Command\DeleteComment\DeleteCommentHandler;
use Slink\Comment\Domain\Comment;
use Slink\Comment\Domain\Repository\CommentStoreRepositoryInterface;
use Slink\Comment\Domain\ValueObject\CommentContent;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Infrastructure\ReadModel\View\UserView;

final class DeleteCommentHandlerTest extends TestCase {
  #[Test]
  public function itDeletesCommentByOwner(): void {
    $commentId = ID::generate();
    $userId = ID::generate();
    $imageId = ID::generate();

    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);
    $imageRepository = $this->createMock(ResourceRepositoryInterface::class);

    $comment = Comment::create(
      $commentId,
      $imageId,
      $userId,
      null,
      CommentContent::fromString('Test comment'),
    );

    $differentUser = $this->createStub(UserView::class);
    $differentUser->method('getUuid')->willReturn(ID::generate()->toString());

    $imageView = new ResourceView($imageId->toString(), ResourceType::Image, $differentUser, 0, DateTime::now());

    $commentStore->expects($this->once())
      ->method('get')
      ->willReturn($comment);

    $imageRepository->expects($this->once())
      ->method('findById')
      ->willReturn($imageView);

    $commentStore->expects($this->once())
      ->method('store')
      ->with($comment);

    $handler = new DeleteCommentHandler($commentStore, $imageRepository);

    $command = new DeleteCommentCommand();

    $handler($command, $commentId->toString(), $imageId->toString(), $userId->toString());

    $this->assertTrue($comment->isDeleted());
  }

  #[Test]
  public function itDeletesCommentByImageOwner(): void {
    $commentId = ID::generate();
    $commentOwnerId = ID::generate();
    $imageOwnerId = ID::generate();
    $imageId = ID::generate();

    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);
    $imageRepository = $this->createStub(ResourceRepositoryInterface::class);

    $comment = Comment::create(
      $commentId,
      $imageId,
      $commentOwnerId,
      null,
      CommentContent::fromString('Test comment'),
    );

    $imageOwner = $this->createStub(UserView::class);
    $imageOwner->method('getUuid')->willReturn($imageOwnerId->toString());

    $imageView = new ResourceView($imageId->toString(), ResourceType::Image, $imageOwner, 0, DateTime::now());

    $commentStore->method('get')->willReturn($comment);
    $imageRepository->method('findById')->willReturn($imageView);

    $commentStore->expects($this->once())
      ->method('store')
      ->with($comment);

    $handler = new DeleteCommentHandler($commentStore, $imageRepository);

    $command = new DeleteCommentCommand();

    $handler($command, $commentId->toString(), $imageId->toString(), $imageOwnerId->toString());

    $this->assertTrue($comment->isDeleted());
  }

  #[Test]
  public function itThrowsForbiddenExceptionWhenUserIsNotOwnerOrImageOwner(): void {
    $this->expectException(ForbiddenException::class);
    $this->expectExceptionMessage('You can only delete your own comments or comments on your images');

    $commentId = ID::generate();
    $commentOwnerId = ID::generate();
    $imageOwnerId = ID::generate();
    $randomUserId = ID::generate();
    $imageId = ID::generate();

    $commentStore = $this->createStub(CommentStoreRepositoryInterface::class);
    $imageRepository = $this->createStub(ResourceRepositoryInterface::class);

    $comment = Comment::create(
      $commentId,
      $imageId,
      $commentOwnerId,
      null,
      CommentContent::fromString('Test comment'),
    );

    $imageOwner = $this->createStub(UserView::class);
    $imageOwner->method('getUuid')->willReturn($imageOwnerId->toString());

    $imageView = new ResourceView($imageId->toString(), ResourceType::Image, $imageOwner, 0, DateTime::now());

    $commentStore->method('get')->willReturn($comment);
    $imageRepository->method('findById')->willReturn($imageView);

    $handler = new DeleteCommentHandler($commentStore, $imageRepository);

    $command = new DeleteCommentCommand();

    $handler($command, $commentId->toString(), $imageId->toString(), $randomUserId->toString());
  }

  #[Test]
  public function itDoesNotThrowWhenDeletingAlreadyDeletedComment(): void {
    $commentId = ID::generate();
    $userId = ID::generate();
    $imageId = ID::generate();

    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);
    $imageRepository = $this->createStub(ResourceRepositoryInterface::class);

    $comment = Comment::create(
      $commentId,
      $imageId,
      $userId,
      null,
      CommentContent::fromString('Test comment'),
    );
    $comment->delete();

    $imageOwner = $this->createStub(UserView::class);
    $imageOwner->method('getUuid')->willReturn(ID::generate()->toString());

    $imageView = new ResourceView($imageId->toString(), ResourceType::Image, $imageOwner, 0, DateTime::now());

    $commentStore->method('get')->willReturn($comment);
    $imageRepository->method('findById')->willReturn($imageView);

    $commentStore->expects($this->once())->method('store');

    $handler = new DeleteCommentHandler($commentStore, $imageRepository);

    $command = new DeleteCommentCommand();

    $handler($command, $commentId->toString(), $imageId->toString(), $userId->toString());
  }

  #[Test]
  public function itHandlesImageWithNullUser(): void {
    $commentId = ID::generate();
    $userId = ID::generate();
    $imageId = ID::generate();

    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);
    $imageRepository = $this->createStub(ResourceRepositoryInterface::class);

    $comment = Comment::create(
      $commentId,
      $imageId,
      $userId,
      null,
      CommentContent::fromString('Test comment'),
    );

    $imageView = new ResourceView($imageId->toString(), ResourceType::Image, null, 0, DateTime::now());

    $commentStore->method('get')->willReturn($comment);
    $imageRepository->method('findById')->willReturn($imageView);

    $commentStore->expects($this->once())->method('store');

    $handler = new DeleteCommentHandler($commentStore, $imageRepository);

    $command = new DeleteCommentCommand();

    $handler($command, $commentId->toString(), $imageId->toString(), $userId->toString());

    $this->assertTrue($comment->isDeleted());
  }
}
