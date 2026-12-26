<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Controller\Image;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Query\GetPublicContent\GetPublicContentQuery;
use Slink\Media\Domain\Enum\Rendition;
use Slink\Shared\Application\Command\CommandBusInterface;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryBusInterface;
use Slink\Shared\Domain\FileSystem\FileStream;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Envelope;
use UI\Http\Rest\Controller\Image\GetPublicImageContentController;
use UI\Http\Rest\Response\MediaStreamResponse;

final class GetPublicImageContentControllerTest extends TestCase {
  private function controller(
    QueryBusInterface $queryBus,
    ?CommandBusInterface $commandBus = null,
  ): GetPublicImageContentController {
    $controller = new GetPublicImageContentController();
    $controller->setQueryBus($queryBus);
    $controller->setCommandBus($commandBus ?? $this->createStub(CommandBusInterface::class));

    return $controller;
  }

  #[Test]
  public function itServesImageFromQueryBus(): void {
    $queryBus = $this->createStub(QueryBusInterface::class);
    $queryBus->method('ask')->willReturn(Item::fromStream(FileStream::fromString('binary-bytes'), 'image/png'));

    $controller = $this->controller($queryBus);

    $response = $controller('image-id', new Request());

    $this->assertInstanceOf(MediaStreamResponse::class, $response);
    $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
  }

  #[Test]
  public function itDispatchesPublicQueryWithImageId(): void {
    $queryBus = $this->createMock(QueryBusInterface::class);
    $queryBus
      ->expects($this->once())
      ->method('ask')
      ->with($this->callback(static function (mixed $query): bool {
        return $query instanceof GetPublicContentQuery
          && $query->mediaId === 'image-id'
          && $query->rendition === Rendition::Preview;
      }))
      ->willReturn(Item::fromStream(FileStream::fromString('binary-bytes'), 'image/png'));

    $controller = $this->controller($queryBus);

    $response = $controller('image-id', new Request());

    $this->assertInstanceOf(MediaStreamResponse::class, $response);
  }
}
