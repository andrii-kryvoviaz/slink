<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Voter;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Resource\Domain\Resource;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Http\DrivesFeeds;

#[Group('sc-1221')]
final class FeedVoterTest extends AccessTestCase {
  use DrivesFeeds;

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

  #[Test]
  #[TestWith(['Add', false])]
  #[TestWith(['Remove', true])]
  #[TestWith(['Arrange', false])]
  public function onlyTheOwnerChangesACollectionFeed(string $case, bool $withResource): void {
    $this->bootActors();
    $collectionId = $this->createCollection($this->ownerToken);
    $resource = null;

    if ($withResource) {
      $resource = $this->imageResource($this->uploadImage($this->nonOwnerToken, false));
    }

    self::assertTrue($this->allows('owner', $case, $this->feedContext($collectionId, $resource)));
    self::assertFalse($this->allows('nonOwner', $case, $this->feedContext($collectionId, $resource)));
    self::assertFalse($this->allows('guest', $case, $this->feedContext($collectionId, $resource)));
  }

  #[Test]
  public function onlyTheirOwnImageIsAddedByTheOwnerOfTheCollection(): void {
    $this->bootActors();
    $collectionId = $this->createCollection($this->ownerToken);
    $own = $this->imageResource($this->uploadImage($this->ownerToken, false));
    $theirs = $this->imageResource($this->uploadImage($this->nonOwnerToken, false));

    self::assertTrue($this->allows('owner', 'Add', $this->feedContext($collectionId, $own)));
    self::assertFalse($this->allows('owner', 'Add', $this->feedContext($collectionId, $theirs)));

    foreach ([$own, $theirs] as $resource) {
      self::assertFalse($this->allows('nonOwner', 'Add', $this->feedContext($collectionId, $resource)));
      self::assertFalse($this->allows('guest', 'Add', $this->feedContext($collectionId, $resource)));
    }
  }

  #[Test]
  public function aGroupIsChangedByTheOwnerOfItsRootFeed(): void {
    $this->bootActors();
    $collectionId = $this->createCollection($this->ownerToken);
    $groupId = $this->seedGroup($collectionId);
    $rootId = (string) $this->database()->fetchOne('SELECT root_id FROM feed WHERE uuid = ?', [$groupId]);

    self::assertSame($collectionId, $rootId);
    self::assertTrue($this->allows('owner', 'Arrange', $this->feedContext($rootId, null)));
    self::assertFalse($this->allows('nonOwner', 'Arrange', $this->feedContext($rootId, null)));
    self::assertFalse($this->allows('guest', 'Arrange', $this->feedContext($rootId, null)));
  }
}
