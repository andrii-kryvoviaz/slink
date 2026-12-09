<?php

declare(strict_types=1);

namespace Tests\Unit\UI\Http\Rest\Controller\User;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Shared\Application\Command\CommandBusInterface;
use Slink\User\Application\Command\LogOut\LogOutCommand;
use UI\Http\Rest\Controller\User\LogOutController;
use UI\Http\Rest\Response\ApiResponse;

final class LogOutControllerTest extends TestCase {
  #[Test]
  public function itHandlesLogOutCommand(): void {
    $commandBus = $this->createMock(CommandBusInterface::class);
    $command = new LogOutCommand('refresh-token');

    $commandBus->expects($this->once())
      ->method('handle')
      ->with($command);

    $controller = new LogOutController();
    $controller->setCommandBus($commandBus);

    $response = $controller($command);

    $this->assertInstanceOf(ApiResponse::class, $response);
    $this->assertEquals(204, $response->getStatusCode());
  }
}
