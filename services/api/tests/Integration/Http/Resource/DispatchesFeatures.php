<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Resource;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Bookmark\Application\Command\AddBookmark\AddBookmarkCommand;
use Slink\Comment\Application\Command\CreateComment\CreateCommentCommand;
use Slink\Comment\Application\Command\CreateComment\CreateCommentHandler;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

trait DispatchesFeatures {
  private function dispatchBookmark(string $resourceId, string $userId): void {
    $this->actAs($userId);
    $this->commandBus()->handleSync(new AddBookmarkCommand($resourceId)->withContext(['userId' => $userId]));
  }

  private function dispatchComment(string $resourceId, string $userId): void {
    $this->actAs($userId);
    $this->commandBus()->handleSync(new CreateCommentCommand('dispatched comment')->withContext([
      self::commentedParameter() => $resourceId,
      'userId' => $userId,
    ]));
  }

  private function assertRefused(\Closure $dispatch): void {
    $failure = null;

    try {
      $dispatch();
    } catch (\Throwable $exception) {
      $failure = $exception;
    }

    self::assertNotNull($failure, 'The command was accepted.');

    while ($failure->getPrevious() !== null) {
      $failure = $failure->getPrevious();
    }

    self::assertNotInstanceOf(\Error::class, $failure, $failure->getMessage());
  }

  private function actAs(string $userId): void {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    $entityManager->clear();

    /** @var TokenStorageInterface $storage */
    $storage = static::getContainer()->get(TokenStorageInterface::class);
    $storage->setToken(new UsernamePasswordToken(new InMemoryUser($userId, null), 'api', ['ROLE_USER']));
  }

  private static function commentedParameter(): string {
    foreach (new \ReflectionMethod(CreateCommentHandler::class, '__invoke')->getParameters() as $parameter) {
      if ((string) $parameter->getType() === 'string' && $parameter->getName() !== 'userId') {
        return $parameter->getName();
      }
    }

    self::fail('The create comment handler takes no id of the commented resource.');
  }
}
