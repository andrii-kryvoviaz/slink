<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Image\DrivesFeedDelivery;
use Tests\Integration\Http\Voter\AccessTestCase;

#[Group('feed-delivery')]
#[Group('sc-1713')]
final class ExploreEventTest extends AccessTestCase {
  use DrivesContracts;
  use DrivesFeedDelivery;
  use DrivesFeeds;

  private const string EXPLORE = 'explore';

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
    $this->recordFeedPublications();
  }

  #[Test]
  public function oneCallSendsOneEventPerItemItAddsOrRemoves(): void {
    $images = $this->images(3);

    $this->added($this->ownerToken, self::EXPLORE, ...$images);
    self::assertEqualsCanonicalizing($this->expected('resource_added', $images), $this->delivered());

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, self::EXPLORE, $images));
    self::assertEqualsCanonicalizing($this->expected('resource_removed', $images), $this->delivered());
  }

  #[Test]
  public function publishingAgainSendsAnEventOnlyForTheNewItem(): void {
    [$published, $new] = $this->images(2);
    $this->added($this->ownerToken, self::EXPLORE, $published);
    $this->delivered();

    $this->added($this->ownerToken, self::EXPLORE, $published);
    self::assertSame([], $this->delivered());

    $this->added($this->ownerToken, self::EXPLORE, $published, $new);
    self::assertSame($this->expected('resource_added', [$new]), $this->delivered());
  }

  #[Test]
  public function aRefusedCallSendsNothing(): void {
    [$published, $first, $second] = $this->images(3);
    $this->added($this->ownerToken, self::EXPLORE, $published);
    $theirs = $this->uploadImage($this->nonOwnerToken, true);
    $this->delivered();

    self::assertSame(403, $this->addToFeed($this->ownerToken, self::EXPLORE, [$first, $second, $theirs]));
    self::assertSame(403, $this->removeFromFeed($this->ownerToken, self::EXPLORE, [$published, $theirs]));

    self::assertSame([], $this->delivered());
  }

  #[Test]
  public function onlyWhatChangedIsAnnouncedWhenAnEntryIsUnknownOrAlreadyDone(): void {
    [$published, $private, $hidden] = $this->images(3);
    $this->added($this->ownerToken, self::EXPLORE, $published);
    $this->delivered();

    $this->assertSucceeded($this->addToFeed($this->ownerToken, self::EXPLORE, [$published, self::UNKNOWN_ID, $private]));
    self::assertSame($this->expected('resource_added', [$private]), $this->delivered());

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, self::EXPLORE, [$hidden, self::UNKNOWN_ID, $private]));
    self::assertSame($this->expected('resource_removed', [$private]), $this->delivered());
  }

  #[Test]
  public function changingTheItemsOfACollectionSendsNoItemEvent(): void {
    [$published, $private] = $this->images(2);
    $this->added($this->ownerToken, self::EXPLORE, $published);
    $this->delivered();
    $collectionId = $this->createCollection($this->ownerToken);

    $this->added($this->ownerToken, $collectionId, $published, $private);
    $this->assertSucceeded($this->moveItem(
      $this->ownerToken,
      $collectionId,
      $this->itemOf($collectionId, $published),
      ['before' => $this->itemOf($collectionId, $private)],
    ));
    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, $collectionId, [$published, $private]));

    self::assertSame([], \array_filter(
      $this->delivered(),
      static fn (array $event): bool => $event['event'] !== 'resource_updated',
    ));
  }

  #[Test]
  #[TestWith(['batch'])]
  #[TestWith(['admin'])]
  #[TestWith(['collection'])]
  #[TestWith(['purge'])]
  public function deletingPublishedImagesSendsOneRemovalForEach(string $deletion): void {
    $adminToken = $this->bootAdministrator();
    $images = $this->images(2);
    $this->added($this->ownerToken, self::EXPLORE, ...$images);
    $collectionId = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, $collectionId, ...$images);
    $this->delivered();
    $this->database();

    match ($deletion) {
      'batch' => $this->assertSucceeded($this->sendJson('DELETE', '/api/images/batch-delete', $this->ownerToken, ['imageIds' => $images])),
      'collection' => $this->assertSucceeded($this->sendJson('DELETE', '/api/collection', $this->ownerToken, ['id' => $collectionId, 'deleteImages' => true])),
      'purge' => $this->assertSucceeded($this->sendJson('DELETE', '/api/user/' . $this->ownerId, $adminToken)),
      default => $this->deleteAsAdmin($adminToken, $images),
    };

    self::assertSame(0, (int) $this->database()->fetchOne('SELECT COUNT(*) FROM image'));
    self::assertEqualsCanonicalizing($this->expected('resource_removed', $images), $this->delivered());
  }

  #[Test]
  public function aFailedDeliveryNamesTheFeedAndTheResource(): void {
    [$imageId] = $this->images(1);
    $this->publisher->fail = true;
    $this->added($this->ownerToken, self::EXPLORE, $imageId);

    for ($attempt = 0; $this->pending() > 0; $attempt++) {
      self::assertLessThan(10, $attempt, 'The delivery never reached the failed transport.');
      $this->connection()->executeStatement("UPDATE message_queue SET available_at = '2000-01-01 00:00:00', delivered_at = NULL WHERE queue_name = 'feed'");
      $this->consumeOne();
    }

    $transport = static::getContainer()->get('messenger.transport.feed_failed');
    self::assertInstanceOf(ListableReceiverInterface::class, $transport);
    $failed = [...$transport->all()];
    self::assertCount(1, $failed);
    $error = $failed[0]->last(ErrorDetailsStamp::class);
    self::assertInstanceOf(ErrorDetailsStamp::class, $error);
    self::assertStringContainsString('Mercure unavailable', $error->getExceptionMessage());
    $entry = \serialize($failed[0]->getMessage()) . $error->getExceptionMessage();
    self::assertStringContainsString($imageId, $entry);
    self::assertStringContainsStringIgnoringCase('explore', $entry);
  }

  /**
   * @return list<string>
   */
  private function images(int $count): array {
    $images = [];

    for ($index = 0; $index < $count; $index++) {
      $images[] = $this->uploadImage($this->ownerToken, false);
    }

    return $images;
  }

  /**
   * @param list<string> $images
   */
  private function deleteAsAdmin(string $token, array $images): void {
    foreach ($images as $imageId) {
      $this->database();
      $this->assertSucceeded($this->sendJson('DELETE', '/api/admin/image/' . $imageId, $token));
    }
  }

  /**
   * @param list<string> $images
   * @return list<array{topic: string, private: bool, event: mixed, id: mixed, type: mixed}>
   */
  private function expected(string $event, array $images): array {
    return \array_map(static fn (string $imageId): array => [
      'topic' => 'feeds/explore',
      'private' => true,
      'event' => $event,
      'id' => $imageId,
      'type' => 'image',
    ], $images);
  }

  /**
   * @return list<array{topic: string, private: bool, event: mixed, id: mixed, type: mixed}>
   */
  private function delivered(): array {
    while ($this->pending() > 0) {
      $this->consumeOne();
    }

    $messages = $this->publisher->messages;
    $this->publisher->messages = [];

    return \array_map(static fn (array $message): array => [
      'topic' => $message['topic'],
      'private' => $message['private'],
      'event' => $message['data']['event'] ?? null,
      'id' => $message['data']['resource']['id'] ?? null,
      'type' => $message['data']['resource']['type'] ?? null,
    ], $messages);
  }
}
