<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Explore;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Voter\AccessTestCase;

#[Group('sc-1720')]
final class ExplorePublishingTest extends AccessTestCase {
  use DrivesContracts;
  use DrivesExplore;
  use DrivesFeeds;

  private const string EXPLORE = 'explore';

  private string $adminToken = '';

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
    $this->setAccessSettings(['allowUnauthenticatedAccess' => true, 'allowGuestUploads' => true]);
    $this->adminToken = $this->bootAdministrator();
  }

  #[Test]
  public function anOwnerPublishesAnImageAndUnpublishesIt(): void {
    $imageId = $this->uploadImage($this->ownerToken, false);

    $this->assertSucceeded($this->addToFeed($this->ownerToken, self::EXPLORE, [$imageId]));

    $items = $this->exploreItems();
    self::assertSame([$imageId], \array_column($items, 'resource_id'));
    self::assertSame($this->ownerId, $items[0]['added_by']);
    self::assertSame($items[0]['root_id'], $items[0]['feed_id']);
    self::assertSame([$imageId], $this->exploreList());
    self::assertTrue($this->reportedPublic($imageId, $this->ownerToken));
    self::assertSame(200, $this->sendJson('GET', \sprintf('/api/image/%s/public', $imageId)));

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, self::EXPLORE, [$imageId]));

    self::assertSame([], $this->explored());
    self::assertSame([], $this->exploreList());
    self::assertFalse($this->reportedPublic($imageId, $this->ownerToken));
    self::assertSame(404, $this->sendJson('GET', \sprintf('/api/image/%s/public', $imageId)));
  }

  #[Test]
  public function oneCallPublishesThreeImagesAndOneCallUnpublishesThem(): void {
    $kept = $this->uploadImage($this->ownerToken, true);
    $changed = [
      $this->uploadImage($this->ownerToken, false),
      $this->uploadImage($this->ownerToken, false),
      $this->uploadImage($this->ownerToken, false),
    ];

    $this->assertSucceeded($this->addToFeed($this->ownerToken, self::EXPLORE, $changed));
    self::assertEqualsCanonicalizing([$kept, ...$changed], $this->explored());
    self::assertEqualsCanonicalizing([$kept, ...$changed], $this->exploreList());

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, self::EXPLORE, $changed));
    self::assertSame([$kept], $this->explored());
    self::assertSame([$kept], $this->exploreList());

    foreach ($changed as $imageId) {
      self::assertSame(1, $this->countRowsByColumn('image', 'uuid', $imageId));
    }
  }

  /**
   * @param list<string> $entries
   */
  #[Test]
  #[TestWith([['theirs'], 403])]
  #[TestWith([['mine', 'theirs'], 403])]
  #[TestWith([['published', 'theirs'], 403])]
  #[TestWith([['mine', 'unknown', 'theirs'], 403])]
  #[TestWith([[], 400])]
  public function aRefusedPublishChangesNothing(array $entries, int $status): void {
    $resources = [
      'mine' => $this->uploadImage($this->ownerToken, false),
      'published' => $this->uploadImage($this->ownerToken, true),
      'theirs' => $this->uploadImage($this->nonOwnerToken, false),
      'unknown' => self::UNKNOWN_ID,
    ];
    $before = $this->everyItem();

    self::assertSame($status, $this->addToFeed($this->ownerToken, self::EXPLORE, self::pick($resources, $entries)));
    self::assertSame($before, $this->everyItem());
  }

  /**
   * @param list<string> $entries
   */
  #[Test]
  #[TestWith([['theirs'], 403])]
  #[TestWith([['mine', 'theirs'], 403])]
  #[TestWith([['mine', 'unknown', 'theirs'], 403])]
  #[TestWith([[], 400])]
  public function aRefusedUnpublishChangesNothing(array $entries, int $status): void {
    $resources = [
      'mine' => $this->uploadImage($this->ownerToken, true),
      'private' => $this->uploadImage($this->ownerToken, false),
      'theirs' => $this->uploadImage($this->nonOwnerToken, true),
      'unknown' => self::UNKNOWN_ID,
    ];
    $before = $this->everyItem();

    self::assertSame($status, $this->removeFromFeed($this->ownerToken, self::EXPLORE, self::pick($resources, $entries)));
    self::assertSame($before, $this->everyItem());
  }

  /**
   * @param list<string> $entries
   * @param list<string> $processed
   * @param list<string> $failed
   * @param list<string> $explored
   */
  #[Test]
  #[TestWith(['POST', 201, ['unknown'], [], ['unknown'], ['published']])]
  #[TestWith(['POST', 201, ['mine', 'unknown', 'published'], ['mine', 'published'], ['unknown'], ['published', 'mine']])]
  #[TestWith(['POST', 201, ['published', 'published'], ['published'], [], ['published']])]
  #[TestWith(['DELETE', 200, ['unknown'], [], ['unknown'], ['published']])]
  #[TestWith(['DELETE', 200, ['published', 'unknown', 'mine'], ['published', 'mine'], ['unknown'], []])]
  #[TestWith(['DELETE', 200, ['mine'], ['mine'], [], ['published']])]
  #[TestWith(['DELETE', 200, ['published', 'hidden'], ['published'], ['hidden'], []])]
  public function eachResourceIsAnsweredForItself(
    string $method,
    int $status,
    array $entries,
    array $processed,
    array $failed,
    array $explored,
  ): void {
    $resources = [
      'mine' => $this->uploadImage($this->ownerToken, false),
      'published' => $this->uploadImage($this->ownerToken, true),
      'hidden' => $this->uploadImage($this->nonOwnerToken, false),
      'unknown' => self::UNKNOWN_ID,
    ];

    self::assertSame($status, $this->change($method, $this->ownerToken, self::pick($resources, $entries)));

    self::assertSame($this->outcome(self::pick($resources, $processed), self::pick($resources, $failed)), $this->responsePayload());
    self::assertEqualsCanonicalizing(self::pick($resources, $explored), $this->explored());
  }

  #[Test]
  public function aHiddenImageOfAnotherUserIsAnsweredLikeAnUnknownOne(): void {
    $hidden = $this->uploadImage($this->ownerToken, false);

    self::assertSame(200, $this->change('DELETE', $this->nonOwnerToken, [$hidden, self::UNKNOWN_ID]));

    self::assertSame($this->outcome([], [$hidden, self::UNKNOWN_ID]), $this->responsePayload());
  }

  #[Test]
  public function whileOnlyPublicImagesAreAllowedAnOwnerCannotUnpublishAnImageThatIsAlreadyHidden(): void {
    $hidden = $this->uploadImage($this->ownerToken, false);
    $this->allowOnlyPublicImages();

    self::assertSame(200, $this->change('DELETE', $this->ownerToken, [$hidden]));
    self::assertSame($this->outcome([], [$hidden]), $this->responsePayload());
    self::assertSame(200, $this->change('DELETE', $this->adminToken, [$hidden]));
    self::assertSame($this->outcome([$hidden]), $this->responsePayload());
  }

  #[Test]
  #[TestWith(['image'])]
  #[TestWith(['collection'])]
  public function nobodyPublishesTheResourceOfAnotherUser(string $type): void {
    $resourceId = $this->resourceOf($type);

    self::assertSame(403, $this->addToFeed($this->nonOwnerToken, self::EXPLORE, [$resourceId]));
    self::assertSame(403, $this->addToFeed($this->adminToken, self::EXPLORE, [$resourceId]));
    self::assertSame(401, $this->addToFeed(null, self::EXPLORE, [$resourceId]));
    self::assertSame([], $this->explored());
  }

  #[Test]
  #[TestWith(['image', false])]
  #[TestWith(['image', true])]
  #[TestWith(['collection', false])]
  #[TestWith(['collection', true])]
  public function anAdminUnpublishesTheResourceOfAnotherUserAndANonOwnerDoesNot(string $type, bool $automatic): void {
    $resourceId = $this->resourceOf($type);
    $this->added($this->ownerToken, self::EXPLORE, $resourceId);
    $this->allowOnlyPublicImages($automatic);

    self::assertSame(403, $this->removeFromFeed($this->nonOwnerToken, self::EXPLORE, [$resourceId]));
    self::assertSame(401, $this->removeFromFeed(null, self::EXPLORE, [$resourceId]));
    self::assertSame([$resourceId], $this->explored());

    $this->assertSucceeded($this->removeFromFeed($this->adminToken, self::EXPLORE, [$resourceId]));
    self::assertSame([], $this->explored());
    self::assertSame(200, $this->removeFromFeed($this->adminToken, self::EXPLORE, [$resourceId]));
    self::assertSame($this->outcome([$resourceId]), $this->responsePayload());
  }

  #[Test]
  #[TestWith([self::UNKNOWN_ID])]
  #[TestWith(['nowhere'])]
  public function anUnknownFeedIsNotFound(string $feed): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $before = $this->everyItem();

    self::assertSame(404, $this->addToFeed($this->ownerToken, $feed, [$imageId]));
    self::assertSame(404, $this->removeFromFeed($this->ownerToken, $feed, [$imageId]));
    self::assertSame($before, $this->everyItem());
  }

  #[Test]
  public function publishingAgainIsProcessedAndKeepsTheFirstItem(): void {
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->added($this->ownerToken, self::EXPLORE, $imageId);
    $this->explore()->executeStatement(
      "UPDATE item SET added_at = '2024-05-06 07:08:09' WHERE resource_id = ?",
      [$imageId],
    );
    $first = $this->exploreItems();
    self::assertCount(1, $first);

    self::assertSame(201, $this->addToFeed($this->ownerToken, self::EXPLORE, [$imageId]));
    self::assertSame(201, $this->addToFeed($this->ownerToken, self::EXPLORE, [$imageId, $imageId]));
    self::assertSame($this->outcome([$imageId]), $this->responsePayload());

    self::assertSame($first, $this->exploreItems());
    self::assertSame([$imageId], $this->exploreList());

    $new = $this->uploadImage($this->ownerToken, false);
    $this->assertSucceeded($this->addToFeed($this->ownerToken, self::EXPLORE, [$imageId, $new]));

    self::assertEqualsCanonicalizing([$imageId, $new], $this->explored());
    self::assertContains($first[0], $this->exploreItems());
  }

  #[Test]
  public function whileOnlyPublicImagesAreAllowedAnOwnerCannotUnpublishAnImage(): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $collectionId = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, self::EXPLORE, $collectionId);
    $this->allowOnlyPublicImages();
    $before = $this->everyItem();
    self::assertCount(2, $before);

    self::assertSame(403, $this->removeFromFeed($this->ownerToken, self::EXPLORE, [$imageId]));
    self::assertSame(403, $this->removeFromFeed($this->ownerToken, self::EXPLORE, [$collectionId, $imageId]));
    self::assertSame($before, $this->everyItem());
    self::assertTrue($this->reportedPublic($imageId, $this->ownerToken));

    $this->assertSucceeded($this->removeFromFeed($this->adminToken, self::EXPLORE, [$imageId]));
    self::assertSame([$collectionId], $this->explored());
    self::assertFalse($this->reportedPublic($imageId, $this->ownerToken));
  }

  #[Test]
  #[TestWith([false])]
  #[TestWith([true])]
  public function anOwnerAlwaysPublishesAndUnpublishesACollection(bool $automatic): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $this->allowOnlyPublicImages($automatic);

    $this->assertSucceeded($this->addToFeed($this->ownerToken, self::EXPLORE, [$collectionId]));
    self::assertSame([$collectionId], $this->explored());

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, self::EXPLORE, [$collectionId]));
    self::assertSame([], $this->explored());
    self::assertSame(1, $this->countRowsByColumn('collection', 'uuid', $collectionId));
  }

  #[Test]
  #[TestWith(['owner', false])]
  #[TestWith(['owner', true])]
  #[TestWith(['admin', false])]
  #[TestWith(['admin', true])]
  public function anEditChangesTheTextAndNeverThePublicity(string $editor, bool $automatic): void {
    $published = $this->uploadImage($this->ownerToken, true);
    $private = $this->uploadImage($this->ownerToken, false);
    $this->allowOnlyPublicImages($automatic);
    $before = $this->exploreItems();
    self::assertSame([$published], \array_column($before, 'resource_id'));

    foreach ([[], ['isPublic' => true], ['isPublic' => false]] as $index => $publicity) {
      foreach ([$published, $private] as $imageId) {
        $description = \sprintf('caption %d', $index);
        $this->assertSucceeded($this->edit($editor, $imageId, ['description' => $description, ...$publicity]));

        self::assertSame($before, $this->exploreItems());
        self::assertSame($description, $this->descriptionOf($imageId));
      }
    }

    self::assertTrue($this->reportedPublic($published, $this->ownerToken));
    self::assertFalse($this->reportedPublic($private, $this->ownerToken));

    $this->assertSucceeded($this->addToFeed($this->ownerToken, self::EXPLORE, [$private]));
    self::assertEqualsCanonicalizing([$published, $private], $this->exploreList());
  }

  #[Test]
  public function theBatchEditNoLongerExists(): void {
    $imageId = $this->uploadImage($this->ownerToken, false);
    $this->explore();

    self::assertContains(
      $this->sendJson('PATCH', '/api/images/batch', $this->ownerToken, ['imageIds' => [$imageId], 'isPublic' => true]),
      [404, 405],
    );
    self::assertSame([], $this->explored());
  }

  #[Test]
  #[TestWith([false])]
  #[TestWith([true])]
  public function onlyAnAdminUnpublishesAGuestUpload(bool $automatic): void {
    $this->allowOnlyPublicImages($automatic);
    $this->client->request('POST', '/api/upload', ['isPublic' => 'false'], ['image' => $this->sampleImage()]);
    $response = $this->client->getResponse();
    self::assertContains($response->getStatusCode(), [200, 201], (string) $response->getContent());
    $imageId = $this->extractId((string) $response->getContent());

    $items = $this->exploreItems();
    self::assertSame([$imageId], \array_column($items, 'resource_id'));
    self::assertNull($items[0]['added_by']);
    self::assertSame([$imageId], $this->exploreList());

    self::assertSame(401, $this->removeFromFeed(null, self::EXPLORE, [$imageId]));
    self::assertSame(403, $this->removeFromFeed($this->nonOwnerToken, self::EXPLORE, [$imageId]));
    self::assertSame($items, $this->exploreItems());

    $this->assertSucceeded($this->removeFromFeed($this->adminToken, self::EXPLORE, [$imageId]));
    self::assertSame([], $this->explored());
    self::assertSame([], $this->exploreList());
  }

  #[Test]
  public function nobodyArrangesExplore(): void {
    $this->uploadImage($this->ownerToken, true);
    $this->uploadImage($this->ownerToken, true);
    $before = $this->exploreItems();
    self::assertCount(2, $before);
    [$itemId, $anchorId] = \array_map(\strval(...), \array_column($before, 'uuid'));

    foreach ([[$this->ownerToken, 403], [$this->adminToken, 403], [null, 401]] as [$token, $status]) {
      self::assertSame($status, $this->moveItem($token, self::EXPLORE, $itemId, ['before' => $anchorId]));
      self::assertSame($status, $this->moveItem($token, self::EXPLORE, $itemId, ['after' => $anchorId]));
    }

    self::assertSame($before, $this->exploreItems());
  }

  private function resourceOf(string $type): string {
    if ($type === 'collection') {
      return $this->createCollection($this->ownerToken);
    }

    return $this->uploadImage($this->ownerToken, false);
  }

  /**
   * @param list<string> $resourceIds
   */
  private function change(string $method, string $token, array $resourceIds): int {
    if ($method === 'POST') {
      return $this->addToFeed($token, self::EXPLORE, $resourceIds);
    }

    return $this->removeFromFeed($token, self::EXPLORE, $resourceIds);
  }

  /**
   * @param list<string> $processed
   * @param list<string> $failed
   * @return array{processed: list<string>, failed: list<array{id: string, reason: string}>}
   */
  private function outcome(array $processed, array $failed = []): array {
    return [
      'processed' => $processed,
      'failed' => \array_map(static fn (string $id): array => ['id' => $id, 'reason' => 'Resource not found'], $failed),
    ];
  }

  /**
   * @param array<string, string> $resources
   * @param list<string> $entries
   * @return list<string>
   */
  private static function pick(array $resources, array $entries): array {
    return \array_map(static fn (string $entry): string => $resources[$entry], $entries);
  }

  /**
   * @param array<string, bool|string> $fields
   */
  private function edit(string $editor, string $imageId, array $fields): int {
    $this->explore();

    return match ($editor) {
      'admin' => $this->sendJson('PATCH', '/api/admin/image/' . $imageId, $this->adminToken, $fields),
      default => $this->sendJson('PATCH', '/api/image/' . $imageId, $this->ownerToken, $fields),
    };
  }

  private function descriptionOf(string $imageId): mixed {
    $this->explore();
    self::assertSame(200, $this->sendJson('GET', \sprintf('/api/image/%s/detail', $imageId), $this->ownerToken));
    /** @var array<string, mixed> $detail */
    $detail = $this->responsePayload()['data'];

    return $detail['caption'] ?? null;
  }
}
