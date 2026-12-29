<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Image;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\Voter\AccessTestCase;

final class BatchVisibilityTest extends AccessTestCase {
  use DrivesContracts;
  use DrivesExplore;
  use DrivesFeedDelivery;

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
    $this->recordFeedPublications();
  }

  /**
   * @param list<string> $ids
   * @phpstan-impure
   */
  private function change(bool $isPublic, array $ids, ?string $token = null): int {
    $this->explore();

    return $this->sendJson('POST', '/api/media/batch/visibility', $token ?? $this->ownerToken, ['ids' => $ids, 'isPublic' => $isPublic]);
  }

  /**
   * @return list<array{string, string}>
   */
  private function delivered(): array {
    while ($this->pending() > 0) {
      $this->consumeOne();
    }

    $events = \array_map(
      static fn (array $message): array => [$message['data']['event'], $message['data']['resource']['id']],
      $this->publisher->messages,
    );
    $this->publisher->messages = [];

    return $events;
  }

  #[Test]
  public function publishingListsTheImagesAndAnnouncesOnlyTheNewOnes(): void {
    $published = $this->uploadImage($this->ownerToken, true);
    $private = $this->uploadImage($this->ownerToken, false);
    $untouched = $this->uploadImage($this->ownerToken, false);
    $this->delivered();
    $before = $this->exploreItems();

    self::assertSame(200, $this->change(true, [$published, $private]));

    self::assertSame(['processed' => [$published, $private], 'failed' => []], $this->responsePayload());
    self::assertSame([['resource_added', $private]], $this->delivered());
    self::assertEqualsCanonicalizing([$published, $private], $this->explored());
    self::assertContains($before[0], $this->exploreItems());
    self::assertFalse($this->isListed($untouched));
  }

  #[Test]
  public function hidingUnlistsTheImagesAndAnnouncesOnlyTheListedOnes(): void {
    $published = $this->uploadImage($this->ownerToken, true);
    $private = $this->uploadImage($this->ownerToken, false);
    $untouched = $this->uploadImage($this->ownerToken, true);
    $this->delivered();

    self::assertSame(200, $this->change(false, [$published, $private]));

    self::assertSame(['processed' => [$published, $private], 'failed' => []], $this->responsePayload());
    self::assertSame([['resource_removed', $published]], $this->delivered());
    self::assertSame([$untouched], $this->explored());
  }

  #[Test]
  #[TestWith([true])]
  #[TestWith([false])]
  public function repeatingARequestChangesNothing(bool $isPublic): void {
    $images = [$this->uploadImage($this->ownerToken, true), $this->uploadImage($this->ownerToken, false)];
    self::assertSame(200, $this->change($isPublic, $images));
    $this->delivered();
    $items = $this->exploreItems();

    self::assertSame(200, $this->change($isPublic, $images));

    self::assertSame(['processed' => $images, 'failed' => []], $this->responsePayload());
    self::assertSame($items, $this->exploreItems());
    self::assertSame([], $this->delivered());
  }

  #[Test]
  #[TestWith([true])]
  #[TestWith([false])]
  public function anImageOfTheNonOwnerAndAnUnknownOneFailAlone(bool $isPublic): void {
    $own = $this->uploadImage($this->ownerToken, !$isPublic);
    $theirs = $this->uploadImage($this->nonOwnerToken, !$isPublic);

    self::assertSame(200, $this->change($isPublic, [$own, $theirs, self::UNKNOWN_ID]));

    self::assertSame([
      'processed' => [$own],
      'failed' => [['id' => $theirs, 'reason' => 'forbidden'], ['id' => self::UNKNOWN_ID, 'reason' => 'not_found']],
    ], $this->responsePayload());
    self::assertSame($isPublic, $this->isListed($own));
    self::assertSame(!$isPublic, $this->isListed($theirs));
  }

  #[Test]
  public function anImageThatCannotBePublishedFailsAlone(): void {
    $images = [$this->uploadImage($this->ownerToken, false), $this->uploadImage($this->ownerToken, false), $this->uploadImage($this->ownerToken, false)];
    $this->delivered();
    $connection = $this->explore();
    $connection->executeStatement(
      'CREATE TRIGGER fail_broken_item_insert BEFORE INSERT ON item WHEN NEW.resource_id = '
      . $connection->quote($images[1])
      . " BEGIN SELECT RAISE(ABORT, 'injected item insert failure'); END",
    );

    try {
      $status = $this->change(true, $images);
    } finally {
      $connection->executeStatement('DROP TRIGGER fail_broken_item_insert');
    }

    self::assertSame(200, $status);
    self::assertSame(
      ['processed' => [$images[0], $images[2]], 'failed' => [['id' => $images[1], 'reason' => 'failed']]],
      $this->responsePayload(),
    );
    self::assertEqualsCanonicalizing([$images[0], $images[2]], $this->explored());
    self::assertEqualsCanonicalizing([['resource_added', $images[0]], ['resource_added', $images[2]]], $this->delivered());
  }

  #[Test]
  public function hidingIsRefusedAsAWholeWhileOnlyPublicImagesAreAllowed(): void {
    $published = $this->uploadImage($this->ownerToken, true);
    $private = $this->uploadImage($this->ownerToken, false);
    $this->allowOnlyPublicImages();
    $this->delivered();
    $items = $this->exploreItems();

    self::assertSame(403, $this->change(false, [$published, $private, self::UNKNOWN_ID]));

    self::assertSame($items, $this->exploreItems());
    self::assertSame([], $this->delivered());

    self::assertSame(200, $this->change(true, [$published, $private]));
    self::assertEqualsCanonicalizing([$published, $private], $this->explored());

    $this->allowOnlyPublicImages(false);
    self::assertSame(200, $this->change(false, [$published, $private]));
    self::assertSame([], $this->explored());
  }
}
