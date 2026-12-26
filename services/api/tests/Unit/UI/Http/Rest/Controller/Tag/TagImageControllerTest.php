<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Controller\Tag;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Media\Application\Command\TagMedia\TagMediaCommand;
use Slink\Resource\Domain\Taggable;
use Slink\Shared\Application\Command\CommandBusInterface;
use Slink\User\Domain\Contracts\UserInterface;
use Tests\Unit\UI\Http\Rest\Controller\Subjects;
use UI\Http\Rest\Controller\Tag\TagImageController;

final class TagImageControllerTest extends TestCase {
  use Subjects;

  #[Test]
  public function itCreatesTagMediaCommandWithCorrectIds(): void {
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
          && $message instanceof TagMediaCommand
          && $message->getImageId() === 'image-789'
          && $message->getTagId() === 'tag-abc';
      }));

    $controller = new TagImageController();
    
    $reflection = new \ReflectionClass($controller);
    $property = $reflection->getProperty('commandBus');

    $property->setValue($controller, $commandBus);

    $response = $controller($this->subject(Taggable::class, 'image-789'), 'tag-abc', $user);

    $this->assertEquals(204, $response->getStatusCode());
  }
}