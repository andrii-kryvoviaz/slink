<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Controller\Tag;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryBusInterface;
use Slink\Tag\Application\Query\GetTagById\GetTagByIdQuery;
use Slink\Tag\Domain\Tag;
use Slink\Tag\Domain\ValueObject\TagName;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;
use Slink\User\Domain\Contracts\UserInterface;
use UI\Http\Rest\Controller\Tag\GetTagByIdController;
use UI\Http\Rest\Response\ApiResponse;

final class GetTagByIdControllerTest extends TestCase {

  #[Test]
  public function itReturnsTagById(): void {
    $queryBus = $this->createMock(QueryBusInterface::class);
    $user = $this->createMock(UserInterface::class);
    $item = Item::fromPayload('tag', ['id' => 'tag-123', 'name' => 'test-tag']);
    
    $user->expects($this->once())
      ->method('getIdentifier')
      ->willReturn('user-123');

    $queryBus->expects($this->once())
      ->method('ask')
      ->with($this->callback(static function (\Symfony\Component\Messenger\Envelope $envelope): bool {
        $query = $envelope->getMessage();

        return $query instanceof GetTagByIdQuery && $query->getId() === 'tag-123';
      }))
      ->willReturn($item);

    $controller = new GetTagByIdController();
    $controller->setQueryBus($queryBus);

    $response = $controller('tag-123', $user);

    $this->assertInstanceOf(ApiResponse::class, $response);
    $this->assertEquals(200, $response->getStatusCode());
  }
}