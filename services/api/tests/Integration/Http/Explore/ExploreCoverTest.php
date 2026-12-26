<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Explore;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Slink\Collection\Domain\Service\CollectionCoverGeneratorInterface;
use Slink\Collection\Infrastructure\Service\CollectionCoverGenerator;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1720')]
final class ExploreCoverTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesExplore;
  use DrivesFeeds;

  private function ownerWhoseCoversCannotBeDeleted(): string {
    $covers = $this->createStub(CollectionCoverGeneratorInterface::class);
    $covers->method('invalidateCover')->willThrowException(new RuntimeException('The storage refuses deletes.'));
    static::getContainer()->set(CollectionCoverGenerator::class, $covers);

    $this->createUser('cover-owner@local.test', 'coverowner', self::PASSWORD);

    return $this->login('coverowner', self::PASSWORD);
  }

  #[Test]
  public function anOwnerPublishesAndUnpublishesWhileCoversCannotBeDeleted(): void {
    $token = $this->ownerWhoseCoversCannotBeDeleted();
    $imageId = $this->uploadImage($token, false);

    $this->addToExplore($token, $imageId);
    self::assertSame([$imageId], $this->explored());

    $this->removeFromExplore($token, $imageId);
    self::assertSame([], $this->explored());
  }

  #[Test]
  public function anOwnerChangesACollectionWhileCoversCannotBeDeleted(): void {
    $token = $this->ownerWhoseCoversCannotBeDeleted();
    $collectionId = $this->createCollection($token);
    [$first, $second] = [$this->uploadImage($token, false), $this->uploadImage($token, false)];

    $this->added($token, $collectionId, $first, $second);
    self::assertSame([$second, $first], $this->listed($collectionId));

    $this->assertSucceeded($this->moveItem($token, $collectionId, $this->itemOf($collectionId, $first), [
      'before' => $this->itemOf($collectionId, $second),
    ]));
    self::assertSame([$first, $second], $this->listed($collectionId));

    $this->assertSucceeded($this->removeFromFeed($token, $collectionId, [$first]));
    self::assertSame([$second], $this->listed($collectionId));
  }
}
