<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Controller\Tag;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Image\Application\Command\TagImage\TagImageCommand;
use Slink\Shared\Application\Command\CommandBusInterface;
use Slink\User\Domain\Contracts\UserInterface;
use UI\Http\Rest\Controller\Tag\TagImageController;

final class TagImageControllerTest extends TestCase {

  #[Test]
  public function itCreatesTagImageCommandWithCorrectIds(): void {
    $commandBus = $this->createMock(CommandBusInterface::class);
    $user = $this->createMock(UserInterface::class);
    
    $user->expects($this->once())
      ->method('getIdentifier')
      ->willReturn('user-456');

    $commandBus->expects($this->once())
      ->method('handle')
      ->with($this->callback(function ($envelope) {
        $message = $envelope->getMessage();
        return $envelope instanceof \Symfony\Component\Messenger\Envelope 
          && $message instanceof TagImageCommand
          && $message->getImageId() === 'image-789'
          && $message->getTagId() === 'tag-abc';
      }));

    $controller = new TagImageController();
    
    $reflection = new \ReflectionClass($controller);
    $property = $reflection->getProperty('commandBus');

    $property->setValue($controller, $commandBus);

    $response = $controller('image-789', 'tag-abc', $user);

    $this->assertEquals(204, $response->getStatusCode());
  }
}