<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Slink\Shared\Domain\ValueObject\ID;
use Tests\Integration\Console\Boot\RollsBackToPreviousRelease;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1221')]
final class FeedUpgradeTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;
  use RollsBackToPreviousRelease;

  #[Test]
  public function aReorderedCollectionKeepsItsCoverAndZipOrderThroughTheUpgrade(): void {
    $ownerId = $this->createUser('feed-upgrade-owner@local.test', 'feedupgradeowner', self::PASSWORD);
    $token = $this->login('feedupgradeowner', self::PASSWORD);
    $collectionId = $this->createCollection($token);
    [$first, $second, $third] = [
      $this->uploadImage($token, false),
      $this->uploadImage($token, false),
      $this->uploadImage($token, false),
    ];

    $this->rollBackToPreviousRelease();

    foreach ([$second, $third, $first] as $index => $imageId) {
      $this->connection()->insert('collection_item', [
        'uuid' => ID::generate()->toString(),
        'collection_id' => $collectionId,
        'item_id' => $imageId,
        'item_type' => 'image',
        'position' => $index + 1,
        'added_at' => '2025-01-01 00:00:00',
      ]);
    }

    $this->bootApplicationOnPreviousReleaseDatabase();

    self::assertSame([$first, $third, $second], $this->listed($collectionId));
    self::assertSame([$ownerId, $ownerId, $ownerId], \array_column($this->items($collectionId), 'added_by'));
    self::assertSame($this->fileNames($second, $third, $first), $this->zippedFiles($token, $collectionId));
    $cover = $this->coverOf($token, $collectionId);
    self::assertSame($this->coverInOrder($token, $second, $third, $first), $cover);
    self::assertNotSame($this->coverInOrder($token, $first, $third, $second), $cover);
  }
}
