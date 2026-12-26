<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Controller\Comment;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Comment\Application\Query\GetCommentsByResource\GetCommentsByResourceQuery;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Resource;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Query\QueryBusInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\HttpFoundation\Request;
use UI\Http\Rest\Controller\Comment\GetCommentsController;

final class GetCommentsControllerTest extends TestCase {
  private const string IMAGE = '7b1f4a52-9c3e-4d6a-8f10-2e5b7c9d1a34';

  private const string OTHER_IMAGE = '0c4e1d2a-5b6f-4a7e-9d8c-1f2e3a4b5c6d';

  private function subject(string $id): Commentable {
    return new class(ID::fromString($id)) implements Commentable {
      public function __construct(private readonly ID $id) {
      }

      public function resource(): Resource {
        return Resource::create($this->id, ResourceType::Image, null, DateTime::now());
      }
    };
  }

  #[Test]
  public function itPassesTheResourceIdToQuery(): void {
    $queryBus = $this->createMock(QueryBusInterface::class);
    $imageId = self::OTHER_IMAGE;
    $collection = new Collection(0, 50, 0, []);

    $queryBus->expects($this->once())
      ->method('ask')
      ->with($this->callback(function ($query) use ($imageId) {
        return $query instanceof GetCommentsByResourceQuery && $query->getResourceId() === $imageId;
      }))
      ->willReturn($collection);

    $controller = new GetCommentsController();
    $controller->setQueryBus($queryBus);

    $controller($this->subject($imageId), new Request());
  }

  #[Test]
  public function itHandlesPaginationParameters(): void {
    $queryBus = $this->createMock(QueryBusInterface::class);
    $imageId = self::IMAGE;
    $page = 2;
    $limit = 25;
    $collection = new Collection(100, $limit, ($page - 1) * $limit, []);

    $queryBus->expects($this->once())
      ->method('ask')
      ->with($this->callback(function ($query) use ($page, $limit) {
        return $query instanceof GetCommentsByResourceQuery && $query->getPage() === $page && $query->getLimit() === $limit;
      }))
      ->willReturn($collection);

    $controller = new GetCommentsController();
    $controller->setQueryBus($queryBus);

    $controller($this->subject($imageId), new Request(), $page, $limit);
  }

  #[Test]
  public function itClampsPageToMinimumOne(): void {
    $queryBus = $this->createMock(QueryBusInterface::class);

    $queryBus->expects($this->once())
      ->method('ask')
      ->with($this->callback(function ($query) {
        return $query instanceof GetCommentsByResourceQuery && $query->getPage() === 1;
      }))
      ->willReturn(new Collection(0, 50, 0, []));

    $controller = new GetCommentsController();
    $controller->setQueryBus($queryBus);

    $controller($this->subject(self::IMAGE), new Request(), 0);
  }

  #[Test]
  public function itClampsLimitToMaximumOneHundred(): void {
    $queryBus = $this->createMock(QueryBusInterface::class);

    $queryBus->expects($this->once())
      ->method('ask')
      ->with($this->callback(function ($query) {
        return $query instanceof GetCommentsByResourceQuery && $query->getLimit() === 100;
      }))
      ->willReturn(new Collection(0, 100, 0, []));

    $controller = new GetCommentsController();
    $controller->setQueryBus($queryBus);

    $controller($this->subject(self::IMAGE), new Request(), 1, 500);
  }

  #[Test]
  public function itClampsLimitToMinimumOne(): void {
    $queryBus = $this->createMock(QueryBusInterface::class);

    $queryBus->expects($this->once())
      ->method('ask')
      ->with($this->callback(function ($query) {
        return $query instanceof GetCommentsByResourceQuery && $query->getLimit() === 1;
      }))
      ->willReturn(new Collection(0, 1, 0, []));

    $controller = new GetCommentsController();
    $controller->setQueryBus($queryBus);

    $controller($this->subject(self::IMAGE), new Request(), 1, -5);
  }

  #[Test]
  public function itUsesDefaultPaginationValues(): void {
    $queryBus = $this->createMock(QueryBusInterface::class);
    $imageId = self::IMAGE;
    $collection = new Collection(0, 20, 0, []);

    $queryBus->expects($this->once())
      ->method('ask')
      ->with($this->callback(function ($query) {
        return $query instanceof GetCommentsByResourceQuery && $query->getPage() === 1 && $query->getLimit() === 20;
      }))
      ->willReturn($collection);

    $controller = new GetCommentsController();
    $controller->setQueryBus($queryBus);

    $controller($this->subject($imageId), new Request());
  }
}
