<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Voter;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Resource\Domain\Resource;
use Slink\Shared\Domain\ValueObject\ID;

trait AsksFeedAccess {
  private static function feedClass(string $name): string {
    self::assertDirectoryExists(\dirname(__DIR__, 4) . '/src/Slink/Feed');

    return self::classIn('Feed', $name);
  }

  private function feed(string $feedId): object {
    $this->forgetLoadedRows();

    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    /** @var class-string $class */
    $class = self::feedClass('Feed');
    $feed = $entityManager->find($class, ID::fromString($feedId));
    self::assertNotNull($feed, 'The feed cannot be loaded.');

    return $feed;
  }

  private function feedContext(string $feedId, ?Resource $resource): object {
    /** @var class-string $contextClass */
    $contextClass = self::feedClass('FeedAccessContext');
    $class = new \ReflectionClass($contextClass);
    $arguments = [];

    foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
      $type = \ltrim((string) $parameter->getType(), '?');

      if (\str_contains($type, Resource::class)) {
        $arguments[] = $resource;

        continue;
      }

      self::assertSame(self::feedClass('Feed'), $type, 'FeedAccessContext takes the feed and the resource.');
      $arguments[] = $this->feed($feedId);
    }

    return $class->newInstanceArgs($arguments);
  }

  private function allows(string $actor, string $case, object $context): bool {
    return $this->decide($actor, \constant(self::feedClass('FeedAccess') . '::' . $case), $context);
  }
}
