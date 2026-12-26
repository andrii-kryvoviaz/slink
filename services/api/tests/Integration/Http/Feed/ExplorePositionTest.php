<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Voter\AccessTestCase;

#[Group('sc-1713')]
final class ExplorePositionTest extends AccessTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use DrivesListing;

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
  }

  #[Test]
  public function positionsFollowThePublishTimeWithinOneSecond(): void {
    $clock = self::mockTime('2026-01-15 12:00:00.100000');
    $this->database();
    $batch = [];

    foreach (['first', 'second', 'third'] as $name) {
      $batch[$name] = $this->uploadImage($this->ownerToken, false);
    }

    $latest = $this->uploadImage($this->ownerToken, false);
    $this->added($this->ownerToken, 'explore', ...\array_values($batch));
    $clock->sleep(0.0005);
    $this->added($this->ownerToken, 'explore', $latest);

    $rows = $this->listing('/api/feeds/explore/items')['data'];
    self::assertCount(4, $rows);
    self::assertSame($latest, $this->resourceIds($rows)[0]);

    $sorted = $rows;
    \usort($sorted, static fn (array $left, array $right): int => [$right['position'], $right['id']] <=> [$left['position'], $left['id']]);
    self::assertSame($this->resourceIds($rows), $this->resourceIds($sorted));
  }
}
