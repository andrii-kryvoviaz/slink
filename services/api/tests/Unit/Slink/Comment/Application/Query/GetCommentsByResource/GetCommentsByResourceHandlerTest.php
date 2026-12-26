<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Comment\Application\Query\GetCommentsByResource;

use Doctrine\ORM\Tools\Pagination\Paginator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Comment\Application\Query\GetCommentsByResource\GetCommentsByResourceHandler;
use Slink\Comment\Application\Query\GetCommentsByResource\GetCommentsByResourceQuery;
use Slink\Comment\Domain\Repository\CommentRepositoryInterface;
use Slink\Comment\Infrastructure\ReadModel\View\CommentView;
use Slink\Media\Domain\Media;
use Slink\Resource\Application\Guard\Capability;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class GetCommentsByResourceHandlerTest extends TestCase {
  private function createMockCommentView(): CommentView {
    $userView = $this->createStub(UserView::class);
    $userView->method('getUuid')->willReturn('user-123');
    $userView->method('getDisplayName')->willReturn('Test User');

    $mock = $this->createStub(CommentView::class);
    $mock->method('getId')->willReturn('comment-123');
    $mock->method('getContent')->willReturn('Test content');
    $mock->method('getText')->willReturn('Test content');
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

  private function createHandler(CommentRepositoryInterface $commentRepository, bool $granted = true): GetCommentsByResourceHandler {
    return new GetCommentsByResourceHandler(
      $commentRepository,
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
    $adapter->method('resourceClass')->willReturn(Media::class);

    $locator = new ResourceAdapterLocator(new ServiceLocator([
      ResourceType::Image->value => static fn (): ResourceAdapterInterface => $adapter,
    ]));

    return new Capability($resources, $locator);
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
      ->method('findByResourceId')
      ->with($imageId, 1, 20)
      ->willReturn($paginator);

    $handler = $this->createHandler($commentRepository);

    $query = new GetCommentsByResourceQuery($imageId);

    $result = $handler($query);

    $this->assertInstanceOf(Collection::class, $result);
  }

  #[Test]
  public function itThrowsNotFoundWhenAccessDenied(): void {
    $commentRepository = $this->createMock(CommentRepositoryInterface::class);
    $commentRepository->expects($this->never())->method('findByResourceId');

    $handler = $this->createHandler($commentRepository, granted: false);

    $query = new GetCommentsByResourceQuery('image-123');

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
      ->method('findByResourceId')
      ->with($imageId, $page, $limit)
      ->willReturn($paginator);

    $handler = $this->createHandler($commentRepository);

    $query = new GetCommentsByResourceQuery($imageId, $page, $limit);

    $handler($query);
  }

  #[Test]
  public function itReturnsCorrectTotalCount(): void {
    $commentRepository = $this->createStub(CommentRepositoryInterface::class);
    $imageId = 'image-123';
    $totalCount = 15;

    $paginator = $this->createPaginatorStub([], $totalCount);

    $commentRepository->method('findByResourceId')->willReturn($paginator);

    $handler = $this->createHandler($commentRepository);

    $query = new GetCommentsByResourceQuery($imageId);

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

    $commentRepository->method('findByResourceId')->willReturn($paginator);

    $handler = $this->createHandler($commentRepository);

    $query = new GetCommentsByResourceQuery($imageId);

    $result = $handler($query);

    $this->assertCount(3, $result->data);
  }
}
