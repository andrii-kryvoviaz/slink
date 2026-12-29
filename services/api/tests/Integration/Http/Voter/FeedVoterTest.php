<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Voter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Feed\Domain\Enum\FeedAccess;
use Tests\Integration\Http\DrivesFeeds;

#[Group('sc-1221')]
final class FeedVoterTest extends AccessTestCase {
  use AsksFeedAccess;
  use DrivesFeeds;

  #[Test]
  #[TestWith([FeedAccess::Add, false])]
  #[TestWith([FeedAccess::Remove, true])]
  #[TestWith([FeedAccess::Arrange, false])]
  public function onlyTheOwnerChangesACollectionFeed(FeedAccess $case, bool $withResource): void {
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

    self::assertTrue($this->allows('owner', FeedAccess::Add, $this->feedContext($collectionId, $own)));
    self::assertFalse($this->allows('owner', FeedAccess::Add, $this->feedContext($collectionId, $theirs)));

    foreach ([$own, $theirs] as $resource) {
      self::assertFalse($this->allows('nonOwner', FeedAccess::Add, $this->feedContext($collectionId, $resource)));
      self::assertFalse($this->allows('guest', FeedAccess::Add, $this->feedContext($collectionId, $resource)));
    }
  }

  #[Test]
  public function aGroupIsChangedByTheOwnerOfItsRootFeed(): void {
    $this->bootActors();
    $collectionId = $this->createCollection($this->ownerToken);
    $groupId = $this->seedGroup($collectionId);
    $rootId = (string) $this->database()->fetchOne('SELECT root_id FROM feed WHERE uuid = ?', [$groupId]);

    self::assertSame($collectionId, $rootId);
    self::assertTrue($this->allows('owner', FeedAccess::Arrange, $this->feedContext($rootId, null)));
    self::assertFalse($this->allows('nonOwner', FeedAccess::Arrange, $this->feedContext($rootId, null)));
    self::assertFalse($this->allows('guest', FeedAccess::Arrange, $this->feedContext($rootId, null)));
  }
}
