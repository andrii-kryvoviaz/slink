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
final class FeedGroupAccessTest extends AccessTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesGroups;
  use DrivesListing;

  private const string TRIP = 'Trip';

  private string $group = '';

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
    $this->fillCollection();
  }

  private function open(string $state): void {
    $this->group = $this->grouped(self::TRIP, 'd', 'c');
    $this->database();

    if ($state === 'shared') {
      $this->publishedCollectionShare($this->collection);
    }

    if ($state === 'published') {
      $this->added($this->ownerToken, 'explore', $this->collection);
    }
  }

  private function tokenOf(string $actor): ?string {
    return match ($actor) {
      'nonOwner' => $this->nonOwnerToken,
      'admin' => $this->bootAdministrator(),
      default => null,
    };
  }

  #[Test]
  #[TestWith(['nonOwner', 'shared'])]
  #[TestWith(['guest', 'shared'])]
  #[TestWith(['nonOwner', 'published'])]
  #[TestWith(['guest', 'published'])]
  public function aViewerOfTheCollectionListsItsGroupsAndTheirItems(string $actor, string $state): void {
    $this->open($state);
    $token = $this->tokenOf($actor);

    self::assertSame(['e', self::TRIP, 'b', 'a'], $this->outline($this->collection, $token));
    self::assertSame(['d', 'c'], $this->outline($this->group, $token));
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function aGroupOfAPrivateCollectionIsNotFoundForOthers(string $actor): void {
    $this->open('private');
    $token = $this->tokenOf($actor);
    $this->database();

    self::assertSame(404, $this->sendJson('GET', \sprintf('/api/feeds/%s/items', $this->group), $token));
  }

  #[Test]
  #[TestWith(['nonOwner', 'private', 403])]
  #[TestWith(['nonOwner', 'shared', 403])]
  #[TestWith(['nonOwner', 'published', 403])]
  #[TestWith(['admin', 'private', 403])]
  #[TestWith(['guest', 'shared', 401])]
  #[TestWith(['guest', 'published', 401])]
  public function everyWriteByAnyoneButTheOwnerIsRefused(string $actor, string $state, int $status): void {
    $this->open($state);
    $token = $this->tokenOf($actor);
    $this->database();
    $added = $this->images['e'];

    if ($token !== null) {
      $added = $this->uploadImage($token, false);
    }

    $loose = $this->item('b');
    $member = $this->item('d');
    $before = $this->state();

    self::assertSame(
      [
        'group' => $status,
        'rename' => $status,
        'ungroup' => $status,
        'move in' => $status,
        'move out' => $status,
        'add' => $status,
        'remove' => $status,
      ],
      [
        'group' => $this->createGroup($token, $this->collection, 'Food', [$loose]),
        'rename' => $this->renameGroup($token, $this->group, 'Food'),
        'ungroup' => $this->ungroup($token, $this->group),
        'move in' => $this->moveItem($token, $this->collection, $loose, ['feed' => $this->group]),
        'move out' => $this->moveItem($token, $this->group, $member, ['feed' => $this->collection]),
        'add' => $this->addToFeed($token, $this->group, [$added]),
        'remove' => $this->removeFromFeed($token, $this->group, [$this->images['d']]),
      ],
    );
    self::assertSame($before, $this->state());
  }

  #[Test]
  #[TestWith(['owner'])]
  #[TestWith(['admin'])]
  public function nobodyGroupsItemsOfExplore(string $actor): void {
    $token = $this->ownerToken;

    if ($actor === 'admin') {
      $token = $this->bootAdministrator();
    }

    $this->database();
    $image = $this->uploadImage($token, false);
    $this->added($token, 'explore', $image);
    $item = (string) $this->database()->fetchOne(
      "SELECT i.uuid FROM item i JOIN feed f ON f.uuid = i.root_id WHERE f.type = 'explore' AND i.resource_id = ?",
      [$image],
    );
    $before = $this->state();

    self::assertSame(403, $this->createGroup($token, 'explore', self::TRIP, [$item]));
    self::assertSame($before, $this->state());
  }
}
