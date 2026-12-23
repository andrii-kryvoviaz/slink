<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Comment\Application\Query\GetCommentsByImage;

use Doctrine\ORM\Tools\Pagination\Paginator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Comment\Application\Query\GetCommentsByImage\GetCommentsByImageHandler;
use Slink\Comment\Application\Query\GetCommentsByImage\GetCommentsByImageQuery;
use Slink\Comment\Domain\Repository\CommentRepositoryInterface;
use Slink\Comment\Infrastructure\ReadModel\View\CommentView;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Infrastructure\Exception\NotFoundException;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class GetCommentsByImageHandlerTest extends TestCase {
  private function createMockCommentView(): CommentView {
    $userView = $this->createStub(UserView::class);
    $userView->method('getUuid')->willReturn('user-123');
    $userView->method('getDisplayName')->willReturn('Test User');

    $mock = $this->createStub(CommentView::class);
    $mock->method('getId')->willReturn('comment-123');
    $mock->method('getContent')->willReturn('Test content');
    $mock->method('getDisplayContent')->willReturn('Test content');
    $mock->method('getCreatedAt')->willReturn(DateTime::now());
    $mock->method('getUpdatedAt')->willReturn(null);
    $mock->method('getDeletedAt')->willReturn(null);
    $mock->method('isDeleted')->willReturn(false);
    $mock->method('isEdited')->willReturn(false);
    $mock->method('getUser')->willReturn($userView);
    $mock->method('getUserId')->willReturn('user-123');
    $mock->method('getReferencedComment')->willReturn(null);
    $mock->method('getReferencedCommentSummary')->willReturn(null);

    return $mock;
  }

  private function createAccess(bool $granted): AuthorizationCheckerInterface {
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn($granted);

    return $access;
  }

  private function createHandler(CommentRepositoryInterface $commentRepository, bool $granted = true): GetCommentsByImageHandler {
    return new GetCommentsByImageHandler(
      $commentRepository,
      $this->createAccess($granted),
    );
  }

  /**
   * @param array<CommentView> $comments
   */
  private function createPaginatorStub(array $comments, int $count): Paginator {
    $paginator = $this->createStub(Paginator::class);
    $paginator->method('getIterator')->willReturn(new \ArrayIterator($comments));
    $paginator->method('count')->willReturn($count);

    return $paginator;
  }

  #[Test]
  public function itReturnsCommentsCollection(): void {
    $commentRepository = $this->createMock(CommentRepositoryInterface::class);
    $imageId = 'image-123';

    $paginator = $this->createPaginatorStub([], 0);

    $commentRepository->expects($this->once())
      ->method('findByImageId')
      ->with($imageId, 1, 20)
      ->willReturn($paginator);

    $handler = $this->createHandler($commentRepository);

    $query = new GetCommentsByImageQuery($imageId);

    $result = $handler($query);

    $this->assertInstanceOf(Collection::class, $result);
  }

  #[Test]
  public function itThrowsNotFoundWhenAccessDenied(): void {
    $commentRepository = $this->createMock(CommentRepositoryInterface::class);
    $commentRepository->expects($this->never())->method('findByImageId');

    $handler = $this->createHandler($commentRepository, granted: false);

    $query = new GetCommentsByImageQuery('image-123');

    $this->expectException(NotFoundException::class);

    $handler($query);
  }

  #[Test]
  public function itPassesPaginationParametersToRepository(): void {
    $commentRepository = $this->createMock(CommentRepositoryInterface::class);
    $imageId = 'image-123';
    $page = 2;
    $limit = 30;

    $paginator = $this->createPaginatorStub([], 0);

    $commentRepository->expects($this->once())
      ->method('findByImageId')
      ->with($imageId, $page, $limit)
      ->willReturn($paginator);

    $handler = $this->createHandler($commentRepository);

    $query = new GetCommentsByImageQuery($imageId, $page, $limit);

    $handler($query);
  }

  #[Test]
  public function itReturnsCorrectTotalCount(): void {
    $commentRepository = $this->createStub(CommentRepositoryInterface::class);
    $imageId = 'image-123';
    $totalCount = 15;

    $paginator = $this->createPaginatorStub([], $totalCount);

    $commentRepository->method('findByImageId')->willReturn($paginator);

    $handler = $this->createHandler($commentRepository);

    $query = new GetCommentsByImageQuery($imageId);

    $result = $handler($query);

    $this->assertEquals($totalCount, $result->total);
  }

  #[Test]
  public function itTransformsCommentsToItems(): void {
    $commentRepository = $this->createStub(CommentRepositoryInterface::class);
    $imageId = 'image-123';

    $comment1 = $this->createMockCommentView();
    $comment2 = $this->createMockCommentView();
    $comment3 = $this->createMockCommentView();

    $paginator = $this->createPaginatorStub([$comment1, $comment2, $comment3], 3);

    $commentRepository->method('findByImageId')->willReturn($paginator);

    $handler = $this->createHandler($commentRepository);

    $query = new GetCommentsByImageQuery($imageId);

    $result = $handler($query);

    $this->assertCount(3, $result->data);
  }
}
