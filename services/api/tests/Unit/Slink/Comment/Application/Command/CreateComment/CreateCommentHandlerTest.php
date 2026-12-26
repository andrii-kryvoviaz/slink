<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Comment\Application\Command\CreateComment;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Comment\Application\Command\CreateComment\CreateCommentCommand;
use Slink\Comment\Application\Command\CreateComment\CreateCommentHandler;
use Slink\Comment\Domain\Comment;
use Slink\Comment\Domain\Repository\CommentStoreRepositoryInterface;
use Slink\Comment\Domain\ValueObject\CommentContent;
use Slink\Image\Domain\Image;
use Slink\Resource\Application\Guard\Capability;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class CreateCommentHandlerTest extends TestCase {
  private function createAccess(bool $granted): AuthorizationCheckerInterface {
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn($granted);

    return $access;
  }

  private function commentOn(string $imageId): Comment {
    return Comment::create(
      ID::generate(),
      ID::fromString($imageId),
      ID::generate(),
      null,
      CommentContent::fromString('Referenced comment'),
    );
  }

  private function createHandler(CommentStoreRepositoryInterface $commentStore, bool $granted = true): CreateCommentHandler {
    return new CreateCommentHandler(
      $commentStore,
      $this->createAccess($granted),
      $this->capability(),
    );
  }

  private function capability(): Capability {
    $resource = $this->createStub(ResourceView::class);
    $resource->method('getType')->willReturn(ResourceType::Image);
    $resource->method('toResource')->willReturn(Resource::create(ID::generate(), ResourceType::Image, null, DateTime::now()));

    $resources = $this->createStub(ResourceRepositoryInterface::class);
    $resources->method('findById')->willReturn($resource);

    $adapter = $this->createStub(ResourceAdapterInterface::class);
    $adapter->method('resourceClass')->willReturn(Image::class);

    $locator = new ResourceAdapterLocator(new ServiceLocator([
      ResourceType::Image->value => static fn (): ResourceAdapterInterface => $adapter,
    ]));

    return new Capability($resources, $locator);
  }

  #[Test]
  public function itThrowsNotFoundWhenAccessDenied(): void {
    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);
    $commentStore->expects($this->never())->method('store');

    $handler = $this->createHandler($commentStore, granted: false);

    $command = new CreateCommentCommand('This is a test comment');

    $this->expectException(NotFoundException::class);

    $handler($command, 'image-123', 'user-456');
  }

  #[Test]
  public function itCreatesReplyCommentSuccessfully(): void {
    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);

    $commentStore->expects($this->once())
      ->method('store')
      ->with($this->callback(function (Comment $comment) {
        return $comment->getReferencedCommentId() !== null;
      }));

    $referenced = $this->commentOn('image-123');
    $commentStore->method('referenced')->willReturn($referenced);

    $handler = $this->createHandler($commentStore);

    $command = new CreateCommentCommand('This is a reply', $referenced->aggregateRootId()->toString());
    $imageId = 'image-123';
    $userId = 'user-456';

    $result = $handler($command, $imageId, $userId);

    $this->assertInstanceOf(ID::class, $result);
  }

  #[Test]
  public function itStoresCommentWithCorrectImageId(): void {
    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);
    $imageId = 'specific-image-id';

    $commentStore->expects($this->once())
      ->method('store')
      ->with($this->callback(function (Comment $comment) use ($imageId) {
        return $comment->getResourceId()->toString() === $imageId;
      }));

    $handler = $this->createHandler($commentStore);

    $command = new CreateCommentCommand('Test comment');

    $handler($command, $imageId, 'user-123');
  }

  #[Test]
  public function itStoresCommentWithCorrectUserId(): void {
    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);
    $userId = 'specific-user-id';

    $commentStore->expects($this->once())
      ->method('store')
      ->with($this->callback(function (Comment $comment) use ($userId) {
        return $comment->getUserId()->toString() === $userId;
      }));

    $handler = $this->createHandler($commentStore);

    $command = new CreateCommentCommand('Test comment');

    $handler($command, 'image-123', $userId);
  }

  #[Test]
  public function itStoresCommentWithCorrectContent(): void {
    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);
    $content = 'This is the exact comment content';

    $commentStore->expects($this->once())
      ->method('store')
      ->with($this->callback(function (Comment $comment) use ($content) {
        return $comment->getContent()->toString() === $content;
      }));

    $handler = $this->createHandler($commentStore);

    $command = new CreateCommentCommand($content);

    $handler($command, 'image-123', 'user-456');
  }

  #[Test]
  public function itCreatesCommentWithoutReferencedComment(): void {
    $commentStore = $this->createMock(CommentStoreRepositoryInterface::class);

    $commentStore->expects($this->once())
      ->method('store')
      ->with($this->callback(function (Comment $comment) {
        return $comment->getReferencedCommentId() === null;
      }));

    $handler = $this->createHandler($commentStore);

    $command = new CreateCommentCommand('Top-level comment');

    $handler($command, 'image-123', 'user-456');
  }

  #[Test]
  public function itReturnsGeneratedCommentId(): void {
    $commentStore = $this->createStub(CommentStoreRepositoryInterface::class);

    $handler = $this->createHandler($commentStore);

    $command = new CreateCommentCommand('Test comment');

    $result1 = $handler($command, 'image-123', 'user-456');
    $result2 = $handler($command, 'image-123', 'user-456');

    $this->assertNotEquals($result1->toString(), $result2->toString());
  }
}
