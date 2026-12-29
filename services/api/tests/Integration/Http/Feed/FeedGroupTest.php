<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Voter\AccessTestCase;

#[Group('sc-1722')]
final class FeedGroupTest extends AccessTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesGroups;
  use DrivesListing;

  private const string TRIP = 'Trip';
  private const string FOOD = 'Food';
  private const array REFUSED = [400, 403, 404];

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
    $this->fillCollection();
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  private function rowsOf(string $table): array {
    return \array_column(
      $this->database()->fetchAllAssociative(\sprintf('SELECT * FROM %s ORDER BY uuid', $table)),
      null,
      'uuid',
    );
  }

  /**
   * @return array<string, string>
   */
  private function files(): array {
    return \array_map(function (string $imageId): string {
      $this->database();
      self::assertSame(200, $this->apiRequest('GET', \sprintf('/api/media/%s.png', $imageId), $this->ownerToken));

      return $this->client->getInternalResponse()->getContent();
    }, $this->images);
  }

  private function moveInto(string $feedId, string $itemId, string $targetId): int {
    return $this->moveItem($this->ownerToken, $feedId, $itemId, ['feed' => $targetId]);
  }

  #[Test]
  public function aGroupTakesThePlaceOfItsNewestMemberAndListsItsMembersNewestFirst(): void {
    self::assertSame(['e', 'd', 'c', 'b', 'a'], $this->outline($this->collection, $this->ownerToken));

    $group = $this->grouped(self::TRIP, 'c', 'd');

    self::assertSame(['e', self::TRIP, 'b', 'a'], $this->outline($this->collection, $this->ownerToken));
    self::assertSame(['d', 'c'], $this->outline($group, $this->ownerToken));
  }

  #[Test]
  public function groupingAddsOneFeedAndOneItemAndChangesOnlyTheFeedOfItsMembers(): void {
    $feeds = $this->rowsOf('feed');
    $items = $this->rowsOf('item');
    $members = [$this->item('b'), $this->item('d')];

    $group = $this->grouped(self::TRIP, 'b', 'd');

    $addedFeeds = \array_diff_key($this->rowsOf('feed'), $feeds);
    self::assertSame([$group], \array_keys($addedFeeds));
    self::assertSame('group', $addedFeeds[$group]['type']);
    self::assertSame($this->collection, $addedFeeds[$group]['root_id']);

    $after = $this->rowsOf('item');
    $groupItem = $this->groupItem($group);
    self::assertSame([$groupItem], \array_keys(\array_diff_key($after, $items)));
    self::assertSame($this->collection, $after[$groupItem]['feed_id']);
    self::assertSame($this->collection, $after[$groupItem]['root_id']);
    self::assertSame($items[$this->item('d')]['position'], $after[$groupItem]['position']);
    unset($after[$groupItem]);

    foreach ($members as $member) {
      $items[$member]['feed_id'] = $group;
    }

    self::assertSame($items, $after);
  }

  #[Test]
  public function groupingAndUngroupingWithForeignKeysOnLosesNothing(): void {
    self::assertSame(1, (int) $this->database()->fetchOne('PRAGMA foreign_keys'));
    $files = $this->files();
    $state = $this->state();
    $media = $this->rowsOf('media');
    $resources = $this->rowsOf('resource');

    $group = $this->grouped(self::TRIP, 'b', 'd');
    self::assertSame(['e', self::TRIP, 'c', 'a'], $this->outline($this->collection, $this->ownerToken));
    $this->assertSucceeded($this->ungroup($this->ownerToken, $group));

    self::assertSame($state, $this->state());
    self::assertSame($media, $this->rowsOf('media'));
    self::assertSame($resources, $this->rowsOf('resource'));
    self::assertSame($files, $this->files());
    self::assertSame(['e', 'd', 'c', 'b', 'a'], $this->outline($this->collection, $this->ownerToken));
  }

  #[Test]
  public function ungroupingRestoresTheOldOrderAfterTheGroupMovedToTheEnd(): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');
    $this->assertSucceeded($this->moveItem(
      $this->ownerToken,
      $this->collection,
      $this->groupItem($group),
      ['after' => $this->item('a')],
    ));
    self::assertSame(['e', 'b', 'a', self::TRIP], $this->outline($this->collection, $this->ownerToken));

    $this->assertSucceeded($this->ungroup($this->ownerToken, $group));

    self::assertSame(['e', 'd', 'c', 'b', 'a'], $this->outline($this->collection, $this->ownerToken));
  }

  #[Test]
  #[TestWith([false])]
  #[TestWith([true])]
  public function ungroupingKeepsTheMembersInPlaceAfterPositionsWereRenumbered(bool $movedToTheEnd): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');
    $this->placeAt($this->item('e'), '0.6');
    $this->placeAt($this->item('d'), '0.5');
    $this->placeAt($this->groupItem($group), '0.5');
    $this->placeAt($this->item('c'), '0.4');
    $this->placeAt($this->item('b'), '0.125 + 2.7755575615628914e-17');
    $this->placeAt($this->item('a'), '0.125');

    if ($movedToTheEnd) {
      $this->placeAt($this->groupItem($group), '0.1');
    }

    $squeezed = $this->rowsOf('item')[$this->item('b')]['position'];

    $this->assertSucceeded($this->moveItem(
      $this->ownerToken,
      $this->collection,
      $this->item('e'),
      ['before' => $this->item('a')],
    ));
    self::assertNotSame($squeezed, $this->rowsOf('item')[$this->item('b')]['position'], 'Precondition: renumbered.');

    $this->assertSucceeded($this->ungroup($this->ownerToken, $group));

    self::assertSame(['d', 'c', 'b', 'e', 'a'], $this->outline($this->collection, $this->ownerToken));
  }

  #[Test]
  #[TestWith(['BEFORE DELETE ON item WHEN OLD.group_id IS NOT NULL'])]
  #[TestWith(["BEFORE DELETE ON feed WHEN OLD.type = 'group'"])]
  public function aFailureDuringUngroupingLeavesTheGroupAndItsMembersUnchanged(string $event): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');
    $state = $this->state();

    self::assertSame(500, $this->failingOn($event, fn (): int => $this->ungroup($this->ownerToken, $group)));

    self::assertSame($state, $this->state());
    self::assertSame(['d', 'c'], $this->outline($group, $this->ownerToken));
  }

  #[Test]
  public function aFailureDuringGroupingLeavesNoGroup(): void {
    $state = $this->state();
    $members = [$this->item('d'), $this->item('c')];

    self::assertSame(500, $this->failingOn(
      'BEFORE UPDATE ON item',
      fn (): int => $this->createGroup($this->ownerToken, $this->collection, self::TRIP, $members),
    ));

    self::assertSame($state, $this->state());
  }

  /**
   * @param \Closure(): int $call
   */
  private function failingOn(string $event, \Closure $call): int {
    $this->database()->executeStatement(
      \sprintf("CREATE TRIGGER fail_group_write %s BEGIN SELECT RAISE(ABORT, 'injected group failure'); END", $event),
    );

    try {
      return $call();
    } finally {
      $this->database()->executeStatement('DROP TRIGGER fail_group_write');
    }
  }

  #[Test]
  public function anImageMovedIntoAGroupAndOutAgainReturnsToItsOldPlace(): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');
    $grouped = $this->state();

    $this->assertSucceeded($this->moveInto($this->collection, $this->item('b'), $group));
    self::assertSame(['e', self::TRIP, 'a'], $this->outline($this->collection, $this->ownerToken));
    self::assertSame(['d', 'c', 'b'], $this->outline($group, $this->ownerToken));

    $this->assertSucceeded($this->moveInto($group, $this->item('b'), $this->collection));
    self::assertSame(['e', self::TRIP, 'b', 'a'], $this->outline($this->collection, $this->ownerToken));
    self::assertSame(['d', 'c'], $this->outline($group, $this->ownerToken));
    self::assertSame($grouped, $this->state());
  }

  #[Test]
  public function anImageMovedNextToANeighbourTakesThePlaceBesideIt(): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');

    $this->assertSucceeded($this->moveItem(
      $this->ownerToken,
      $this->collection,
      $this->item('a'),
      ['feed' => $group, 'before' => $this->item('c')],
    ));
    self::assertSame(['d', 'a', 'c'], $this->outline($group, $this->ownerToken));
    self::assertSame(['e', self::TRIP, 'b'], $this->outline($this->collection, $this->ownerToken));

    $this->assertSucceeded($this->moveItem(
      $this->ownerToken,
      $group,
      $this->item('d'),
      ['feed' => $this->collection, 'after' => $this->item('b')],
    ));
    self::assertSame(['a', 'c'], $this->outline($group, $this->ownerToken));
    self::assertSame(['e', self::TRIP, 'b', 'd'], $this->outline($this->collection, $this->ownerToken));
  }

  #[Test]
  public function anImageMovesFromOneGroupToAnotherOfTheSameCollection(): void {
    $trip = $this->grouped(self::TRIP, 'e', 'd');
    $food = $this->grouped(self::FOOD, 'b', 'a');

    $this->assertSucceeded($this->moveInto($trip, $this->item('d'), $food));

    self::assertSame(['e'], $this->outline($trip, $this->ownerToken));
    self::assertSame(['d', 'b', 'a'], $this->outline($food, $this->ownerToken));
  }

  #[Test]
  #[TestWith(['a collection'])]
  #[TestWith(['a group of another collection'])]
  #[TestWith(['explore'])]
  #[TestWith(['an unknown feed'])]
  public function aTargetOutsideTheCollectionIsRefused(string $target): void {
    $this->grouped(self::TRIP, 'd', 'c');
    $other = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, $other, $this->images['e']);
    $targetId = match ($target) {
      'a collection' => $other,
      'a group of another collection' => $this->groupedIn($other, self::FOOD, $this->itemOf($other, $this->images['e'])),
      'explore' => (string) $this->database()->fetchOne("SELECT uuid FROM feed WHERE type = 'explore'"),
      default => self::UNKNOWN_ID,
    };
    $state = $this->state();

    self::assertContains($this->moveInto($this->collection, $this->item('b'), $targetId), self::REFUSED);
    self::assertSame($state, $this->state());
  }

  #[Test]
  public function aGroupIsNotMovedIntoAGroup(): void {
    $trip = $this->grouped(self::TRIP, 'd', 'c');
    $food = $this->grouped(self::FOOD, 'b');
    $state = $this->state();

    self::assertContains($this->moveInto($this->collection, $this->groupItem($trip), $food), self::REFUSED);
    self::assertContains($this->moveInto($this->collection, $this->groupItem($trip), $trip), self::REFUSED);
    self::assertSame($state, $this->state());
  }

  #[Test]
  public function aGroupWithoutMembersIsRefused(): void {
    $state = $this->state();

    self::assertSame(422, $this->createGroup($this->ownerToken, $this->collection, self::FOOD, []));
    self::assertSame($state, $this->state());
  }

  #[Test]
  #[TestWith(['unknown'])]
  #[TestWith(['elsewhere'])]
  #[TestWith(['in a group'])]
  #[TestWith(['a group'])]
  public function aMemberThatIsNotAnImageOfThatFeedIsRefused(string $member): void {
    $trip = $this->grouped(self::TRIP, 'd', 'c');
    $other = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, $other, $this->images['e']);
    $memberId = match ($member) {
      'elsewhere' => $this->itemOf($other, $this->images['e']),
      'in a group' => $this->item('d'),
      'a group' => $this->groupItem($trip),
      default => self::UNKNOWN_ID,
    };
    $loose = $this->item('b');
    $state = $this->state();

    self::assertSame(400, $this->createGroup($this->ownerToken, $this->collection, self::FOOD, [$loose, $memberId]));
    self::assertSame($state, $this->state());
  }

  #[Test]
  public function aGroupInsideAGroupIsRefused(): void {
    $trip = $this->grouped(self::TRIP, 'd', 'c');
    $member = $this->item('d');
    $state = $this->state();

    self::assertSame(400, $this->createGroup($this->ownerToken, $trip, self::FOOD, [$member]));
    self::assertSame($state, $this->state());
  }

  #[Test]
  public function renamingAGroupChangesItsNameOnly(): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');
    $feeds = $this->rowsOf('feed');
    $items = $this->rowsOf('item');

    $this->assertSucceeded($this->renameGroup($this->ownerToken, $group, self::FOOD));

    $feeds[$group]['name'] = self::FOOD;
    self::assertSame($feeds, $this->rowsOf('feed'));
    self::assertSame($items, $this->rowsOf('item'));
    self::assertSame(['e', self::FOOD, 'b', 'a'], $this->outline($this->collection, $this->ownerToken));
  }

  #[Test]
  public function aCollectionIsNeitherRenamedNorDissolvedAsAGroup(): void {
    $this->grouped(self::TRIP, 'd', 'c');
    $state = $this->state();

    self::assertSame(404, $this->renameGroup($this->ownerToken, $this->collection, self::FOOD));
    self::assertContains($this->ungroup($this->ownerToken, $this->collection), [400, 404]);
    self::assertSame($state, $this->state());
  }

  #[Test]
  public function addingAGroupedImageToItsCollectionChangesNothing(): void {
    $this->grouped(self::TRIP, 'd', 'c');
    $state = $this->state();

    $this->added($this->ownerToken, $this->collection, $this->images['d']);

    self::assertSame($state, $this->state());
  }

  #[Test]
  public function imagesAddedToAGroupAreListedInItAndNotAtTheTopLevel(): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');
    $this->database();
    $this->images['f'] = $this->uploadImage($this->ownerToken, false);
    $this->images['g'] = $this->uploadImage($this->ownerToken, false);

    $this->added($this->ownerToken, $group, $this->images['f'], $this->images['g']);

    self::assertSame(['g', 'f', 'd', 'c'], $this->outline($group, $this->ownerToken));
    self::assertSame(['e', self::TRIP, 'b', 'a'], $this->outline($this->collection, $this->ownerToken));
    self::assertSame($this->collection, $this->rowsOf('item')[$this->item('f')]['root_id']);
  }

  #[Test]
  #[TestWith(['theirs', 403])]
  #[TestWith(['collection', 400])]
  public function aGroupRefusesAWholeListForOneResourceItsCollectionRefuses(string $entry, int $status): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');
    $this->database();
    $mine = $this->uploadImage($this->ownerToken, false);
    $refused = match ($entry) {
      'theirs' => $this->uploadImage($this->nonOwnerToken, false),
      default => $this->createCollection($this->ownerToken),
    };
    $state = $this->state();

    self::assertSame($status, $this->addToFeed($this->ownerToken, $group, [$mine, $refused]));
    self::assertSame($state, $this->state());
  }

  #[Test]
  public function anUnknownImageAddedToAGroupFailsAndTheRestIsAdded(): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');
    $this->database();
    $this->images['f'] = $this->uploadImage($this->ownerToken, false);

    self::assertSame(201, $this->addToFeed($this->ownerToken, $group, [$this->images['f'], self::UNKNOWN_ID]));
    self::assertSame([
      'processed' => [$this->images['f']],
      'failed' => [['id' => self::UNKNOWN_ID, 'reason' => 'not_found']],
    ], $this->responsePayload());
    self::assertSame(['f', 'd', 'c'], $this->outline($group, $this->ownerToken));
  }

  #[Test]
  public function oneRemovalFromTheCollectionTakesAGroupedAndAnUngroupedImage(): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, $this->collection, [$this->images['d'], $this->images['b']]));

    self::assertSame(['e', self::TRIP, 'a'], $this->outline($this->collection, $this->ownerToken));
    self::assertSame(['c'], $this->outline($group, $this->ownerToken));
    self::assertCount(5, $this->rowsOf('media'));
  }

  #[Test]
  public function aRemovalNamingAnImageThatIsNotInTheFeedRemovesOnlyTheOthers(): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');
    $this->database();
    $loose = $this->uploadImage($this->ownerToken, false);

    self::assertSame(200, $this->removeFromFeed($this->ownerToken, $group, [$this->images['d'], $this->images['b']]));
    self::assertSame(['c'], $this->outline($group, $this->ownerToken));
    self::assertSame(['e', self::TRIP, 'b', 'a'], $this->outline($this->collection, $this->ownerToken));

    self::assertSame(200, $this->removeFromFeed($this->ownerToken, $this->collection, [$this->images['c'], $this->images['b'], $loose]));
    self::assertSame(['e', self::TRIP, 'a'], $this->outline($this->collection, $this->ownerToken));
  }

  #[Test]
  public function aGroupStaysEmptyAfterItsLastMembersLeaveUntilItIsDissolved(): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, $group, [$this->images['d']]));
    $this->assertSucceeded($this->moveInto($group, $this->item('c'), $this->collection));

    self::assertSame([], $this->outline($group, $this->ownerToken));
    self::assertSame(['e', self::TRIP, 'c', 'b', 'a'], $this->outline($this->collection, $this->ownerToken));

    $this->assertSucceeded($this->ungroup($this->ownerToken, $group));

    self::assertSame(['e', 'c', 'b', 'a'], $this->outline($this->collection, $this->ownerToken));
    self::assertArrayNotHasKey($group, $this->rowsOf('feed'));
  }

  #[Test]
  public function deletingTheCollectionLeavesNoFeedOrItemOfIt(): void {
    $this->grouped(self::TRIP, 'd', 'c');
    $this->grouped(self::FOOD, 'b');
    $this->database();

    $this->assertSucceeded($this->sendJson('DELETE', \sprintf('/api/collections/%s', $this->collection), $this->ownerToken));

    self::assertSame(['explore'], \array_column($this->rowsOf('feed'), 'type'));
    self::assertSame([], $this->rowsOf('item'));
    self::assertCount(5, $this->rowsOf('media'));
  }

  #[Test]
  #[TestWith(['before'])]
  #[TestWith(['after'])]
  public function anItemIsPlacedOnlyNextToAnItemOfTheFeedItEndsUpIn(string $side): void {
    $trip = $this->grouped('Trip', 'd');
    $food = $this->grouped('Food', 'c');
    $items = ['a' => $this->item('a'), 'b' => $this->item('b'), 'c' => $this->item('c'), 'd' => $this->item('d')];
    $before = $this->state();

    foreach ([
      [$items['a'], ['feed' => $food, $side => $items['d']]],
      [$items['a'], ['feed' => $food, $side => $items['b']]],
      [$items['a'], [$side => $items['d']]],
      [$items['d'], ['feed' => $this->collection, $side => $items['c']]],
      [$items['d'], [$side => $items['b']]],
    ] as [$moved, $place]) {
      self::assertSame(400, $this->moveItem($this->ownerToken, $this->collection, $moved, $place), (string) $this->client->getResponse()->getContent());
      self::assertSame([$side], $this->violatedProperties());
    }

    self::assertSame($before, $this->state());
    $this->assertSucceeded($this->moveItem($this->ownerToken, $this->collection, $items['a'], [$side => $this->groupItem($trip)]));
  }
}
