<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Controller\Tag;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Resource\Domain\Taggable;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Query\QueryBusInterface;
use Slink\Tag\Application\Query\GetImageTags\GetImageTagsQuery;
use Slink\User\Domain\Contracts\UserInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Envelope;
use Tests\Unit\UI\Http\Rest\Controller\Subjects;
use UI\Http\Rest\Controller\Tag\GetImageTagsController;
use UI\Http\Rest\Response\ApiResponse;

final class GetImageTagsControllerTest extends TestCase {
  use Subjects;

  #[Test]
  public function itReturnsImageTags(): void {
    $queryBus = $this->createMock(QueryBusInterface::class);
    $user = $this->createStub(UserInterface::class);
    $collection = new Collection(1, 2, 2, []);
    
    $user->method('getIdentifier')->willReturn('user-123');

    $queryBus->expects($this->once())
      ->method('ask')
      ->with($this->callback(function (Envelope $envelope) {
        $message = $envelope->getMessage();
        return $message instanceof GetImageTagsQuery &&
               $message->getImageId() === 'image-123';
      }))
      ->willReturn($collection);

    $controller = new GetImageTagsController();
    $controller->setQueryBus($queryBus);

    $response = $controller(new Request(), $this->subject(Taggable::class, 'image-123'), $user);

    $this->assertInstanceOf(ApiResponse::class, $response);
    $this->assertEquals(200, $response->getStatusCode());
  }
}