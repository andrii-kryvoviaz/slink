<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Concurrency;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Feed\DrivesGroups;
use Tests\Integration\Http\Feed\DrivesListing;

#[Group('sc-1722')]
final class ConcurrentGroupTest extends ConcurrentRequestTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesGroups;
  use DrivesListing;

  private const string TRIP = 'Trip';

  private string $ownerToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('group-race-owner@local.test', 'groupraceowner', self::PASSWORD);
    $this->ownerToken = $this->login('groupraceowner', self::PASSWORD);
    $this->fillCollection();
  }

  /**
   * @param array<string, mixed> $body
   * @param \Closure(): int $write
   */
  private function overlapped(string $method, string $path, array $body, \Closure $write): int {
    $overlapping = null;
    $this->beforeTheNextTransaction(function () use (&$overlapping, $method, $path, $body): void {
      $overlapping = $this->requestFromAnotherKernel($method, $path, $this->ownerToken, $body);
    });

    $status = $write();

    self::assertContains($overlapping['status'] ?? null, self::SUCCESS, $overlapping['body'] ?? '');

    return $status;
  }

  #[Test]
  #[TestWith(['group'])]
  #[TestWith(['ungroup'])]
  #[TestWith(['rename'])]
  #[TestWith(['move in'])]
  public function aGroupWriteOverlappingAMoveOfTheSameCollectionAnswersConflictAndWritesNothing(string $write): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');
    $loose = $this->item('b');
    $member = $this->item('d');

    $status = $this->overlapped(
      'PATCH',
      \sprintf('/api/feeds/%s/items/%s', $group, $member),
      ['feed' => $this->collection],
      fn (): int => match ($write) {
        'group' => $this->createGroup($this->ownerToken, $this->collection, 'Food', [$loose]),
        'ungroup' => $this->ungroup($this->ownerToken, $group),
        'rename' => $this->renameGroup($this->ownerToken, $group, 'Food'),
        default => $this->moveItem($this->ownerToken, $this->collection, $loose, ['feed' => $group]),
      },
    );

    self::assertSame(409, $status, (string) $this->client->getResponse()->getContent());
    self::assertSame(['c'], $this->outline($group, $this->ownerToken));
    self::assertCount(1, \array_filter($this->outline($this->collection, $this->ownerToken), static fn (string $name): bool => $name === self::TRIP));
    self::assertSame(1, (int) $this->database()->fetchOne("SELECT COUNT(*) FROM feed WHERE type = 'group'"));
  }

  #[Test]
  public function anImageAddedToAGroupWhileItIsDissolvedStaysInTheCollection(): void {
    $group = $this->grouped(self::TRIP, 'd', 'c');
    $this->images['f'] = $this->uploadImage($this->ownerToken, false);

    $this->assertSucceeded($this->overlapped(
      'POST',
      \sprintf('/api/feeds/%s/items', $group),
      ['resourceIds' => [$this->images['f']]],
      fn (): int => $this->ungroup($this->ownerToken, $group),
    ));

    self::assertSame(['f', 'e', 'd', 'c', 'b', 'a'], $this->outline($this->collection, $this->ownerToken));
  }

  #[Test]
  public function groupingAnImageThatIsRemovedMeanwhileIsRefusedAndLeavesNoGroup(): void {
    $members = [$this->item('d'), $this->item('c')];

    self::assertSame(400, $this->overlapped(
      'DELETE',
      \sprintf('/api/feeds/%s/items', $this->collection),
      ['resourceIds' => [$this->images['d']]],
      fn (): int => $this->createGroup($this->ownerToken, $this->collection, self::TRIP, $members),
    ));

    self::assertSame(['e', 'c', 'b', 'a'], $this->outline($this->collection, $this->ownerToken));
    self::assertSame(0, (int) $this->database()->fetchOne("SELECT COUNT(*) FROM feed WHERE type = 'group'"));
  }
}
