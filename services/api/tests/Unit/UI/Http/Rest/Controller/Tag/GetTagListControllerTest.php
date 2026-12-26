<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Controller\Tag;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Query\QueryBusInterface;
use Slink\Tag\Application\Query\GetTagList\GetTagListQuery;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;
use Slink\User\Domain\Contracts\UserInterface;
use Symfony\Component\HttpFoundation\Request;
use UI\Http\Rest\Controller\Tag\GetTagListController;
use UI\Http\Rest\Response\ApiResponse;

final class GetTagListControllerTest extends TestCase {

  #[Test]
  public function itReturnsTagList(): void {
    $queryBus = $this->createMock(QueryBusInterface::class);
    $user = $this->createMock(UserInterface::class);
    $collection = new Collection(1, 50, 2, []);
    
    $user->expects($this->once())
      ->method('getIdentifier')
      ->willReturn('user-123');

    $queryBus->expects($this->once())
      ->method('ask')
      ->with($this->isInstanceOf(\Symfony\Component\Messenger\Envelope::class))
      ->willReturn($collection);

    $controller = new GetTagListController();
    $controller->setQueryBus($queryBus);

    $query = new GetTagListQuery();

    $response = $controller($query, $user, new Request());

    $this->assertInstanceOf(ApiResponse::class, $response);
    $this->assertEquals(200, $response->getStatusCode());
  }
}