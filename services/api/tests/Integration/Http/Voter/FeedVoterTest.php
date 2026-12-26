<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Voter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesFeeds;

#[Group('sc-1221')]
final class FeedVoterTest extends AccessTestCase {
  use AsksFeedAccess;
  use DrivesFeeds;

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
