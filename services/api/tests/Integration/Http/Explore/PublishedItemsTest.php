<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Explore;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Representation\Shape\Options;
use Slink\Representation\Shape\Processor;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesExplore;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\Image\DrivesFeedDelivery;
use Tests\Integration\Http\Voter\AccessTestCase;

#[Group('sc-1723')]
final class PublishedItemsTest extends AccessTestCase {
  use DrivesContracts;
  use DrivesExplore;
  use DrivesFeedDelivery;
  use DrivesFeeds;

  private string $collection = '';
  private string $image = '';
  private string $theirs = '';

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
    $this->image = $this->uploadImage($this->ownerToken, false);
    $this->theirs = $this->uploadImage($this->bootAdministrator(), false);
    $this->collection = $this->collectionWith($this->image);
    $this->seedCollectionItem($this->collection, $this->theirs);
    $this->added($this->ownerToken, 'explore', $this->collection);
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function aViewerIsNotListedAnImageThatItsAdderDoesNotOwn(string $actor): void {
    $token = $this->tokenOf($actor);

    self::assertSame([[$this->image], 1], $this->feed($token));
    self::assertSame([[$this->image], 1], $this->page($token));
    self::assertSame([[$this->image], 1], $this->feed($token, '?limit=1'));
    self::assertSame([[$this->image], 1], $this->page($token, '?limit=1'));
  }

  #[Test]
  public function theOwnerOfTheCollectionIsListedEveryImage(): void {
    self::assertSame([[$this->theirs, $this->image], 2], $this->feed($this->ownerToken));
    self::assertEqualsCanonicalizing([$this->theirs, $this->image], $this->page($this->ownerToken)[0]);
    self::assertSame(2, $this->page($this->ownerToken)[1]);

    $this->assertSucceeded($this->removeFromFeed($this->ownerToken, $this->collection, [$this->theirs]));

    self::assertSame([[$this->image], 1], $this->feed($this->ownerToken));
  }

  #[Test]
  public function anImageInsideAGroupIsNotListedEither(): void {
    $group = $this->seedGroup($this->collection);
    $this->putIntoGroup($group, $this->collection, $this->theirs);

    self::assertSame([[], 0], $this->listing(\sprintf('/api/feeds/%s/items', $group), $this->nonOwnerToken));
    self::assertSame([[$this->theirs], 1], $this->listing(\sprintf('/api/feeds/%s/items', $group), $this->ownerToken));
  }

  #[Test]
  #[TestWith(['nonOwner'])]
  #[TestWith(['guest'])]
  public function anImageThatTheViewerMayViewOnItsOwnStaysListed(string $actor): void {
    $token = $this->tokenOf($actor);
    $this->insertExploreItem($this->theirs);

    self::assertSame([[$this->theirs, $this->image], 2], $this->feed($token));
    self::assertEqualsCanonicalizing([$this->theirs, $this->image], $this->page($token)[0]);
    self::assertSame(2, $this->page($token)[1]);
    self::assertSame(2, $this->tileCount($token));
    $this->assertEveryListedImageOpens($token);
  }

  #[Test]
  public function anExploreImageIsLeftOutForAGuestWhoMayNotViewExplore(): void {
    $this->insertExploreItem($this->theirs);
    $this->publishedCollectionShare($this->collection);
    $this->setAccessSettings(['allowUnauthenticatedAccess' => false, 'requireAuthForCollectionShares' => false]);

    self::assertSame([[$this->image], 1], $this->feed(null));
    self::assertSame([[$this->image], 1], $this->page(null));
    $this->assertEveryListedImageOpens(null);
  }

  #[Test]
  public function theOwnerOfAnImageIsListedItInTheCollectionOfAnotherUser(): void {
    $token = $this->login('accessadmin', self::PASSWORD);

    self::assertSame([[$this->theirs, $this->image], 2], $this->feed($token));
    self::assertSame(2, $this->page($token)[1]);
    self::assertSame(2, $this->tileCount($token));
    $this->assertEveryListedImageOpens($token);
  }

  #[Test]
  #[TestWith(['published'])]
  #[TestWith(['locked'])]
  #[TestWith(['expired'])]
  public function anImageHeldByAnotherCollectionOfItsOwnerIsLeftOut(string $state): void {
    $clock = self::mockTime();
    $adminToken = $this->login('accessadmin', self::PASSWORD);
    $other = $this->createCollection($adminToken);
    $this->added($adminToken, $other, $this->theirs);

    if ($state === 'published') {
      $this->added($adminToken, 'explore', $other);
    } else {
      $share = $this->createCollectionShare($adminToken, $other);
      $this->publishShare($adminToken, $share);

      if ($state === 'locked') {
        $this->setSharePassword($adminToken, $share, self::SHARE_PASSWORD);
      } else {
        $this->setShareExpiration($adminToken, $share, $this->futureIso(1));
        $clock->sleep(2);
      }
    }

    self::assertSame([[$this->image], 1], $this->feed(null));
    self::assertSame([[$this->image], 1], $this->page(null));
    $this->assertEveryListedImageOpens(null);
  }

  #[Test]
  #[TestWith(['nonOwner', 1])]
  #[TestWith(['guest', 1])]
  #[TestWith(['owner', 2])]
  public function theTileCountsTheImagesThatItsViewerIsListed(string $actor, int $count): void {
    $token = $this->tokenOf($actor);

    self::assertSame($count, $this->tileCount($token));
    self::assertSame($count, $this->feed($token)[1]);
    self::assertSame($count, $this->page($token)[1]);
  }

  #[Test]
  #[TestWith(['nonOwner', 0])]
  #[TestWith(['guest', 0])]
  #[TestWith(['owner', 1])]
  public function aGroupCountsTheImagesThatItsViewerIsListed(string $actor, int $count): void {
    $token = $this->tokenOf($actor);
    $group = $this->seedGroup($this->collection);
    $this->putIntoGroup($group, $this->collection, $this->theirs);

    [$rows] = $this->answer(\sprintf('/api/feeds/%s/items', $this->collection), $token);
    $groups = \array_column($rows, 'group', 'id');

    self::assertSame([$count], \array_column($groups, 'itemCount'));
    self::assertSame($count, $this->listing(\sprintf('/api/feeds/%s/items', $group), $token)[1]);
  }

  #[Test]
  public function aLiveUpdateOfTheCollectionCarriesNoCount(): void {
    $this->recordFeedPublications();
    $this->database();

    self::assertSame(200, $this->sendJson('PATCH', '/api/collection', $this->ownerToken, [
      'id' => $this->collection,
      'name' => 'renamed',
    ]));

    $update = $this->lastDelivery();
    self::assertSame('resource_updated', $update['event']);
    self::assertSame('renamed', $update['resource']['collection']['name'] ?? null);
    self::assertArrayNotHasKey('itemCount', $update['resource']['collection']);
  }

  #[Test]
  public function theLiveArrivalOfTheCollectionCarriesNoCount(): void {
    $this->recordFeedPublications();
    $this->database();

    $arrival = $this->lastDelivery();
    self::assertSame('resource_added', $arrival['event']);
    self::assertSame($this->collection, $arrival['resource']['id'] ?? null);
    self::assertArrayHasKey('position', $arrival['item'] ?? []);
    self::assertArrayHasKey('name', $arrival['resource']['collection'] ?? []);
    self::assertArrayNotHasKey('itemCount', $arrival['resource']['collection']);
  }

  #[Test]
  public function aShapeWithoutACountDoesNotCountTheItems(): void {
    [$counted, $countedQueries] = $this->shape(new Options());
    [$plain, $plainQueries] = $this->shape(new Options(counted: false));

    self::assertSame(1, $counted['itemCount'] ?? null);
    self::assertCount(1, $countedQueries);
    self::assertArrayNotHasKey('itemCount', $plain);
    self::assertSame([], $plainQueries);
  }

  /**
   * @return array{0: array<string, mixed>, 1: list<string>}
   */
  private function shape(Options $options): array {
    $container = static::getContainer();
    /** @var Processor $processor */
    $processor = $container->get(Processor::class);
    /** @var DebugDataHolder $holder */
    $holder = $container->get('doctrine.debug_data_holder');
    $this->database();
    $holder->reset();

    /** @var array<string, array{collection: array<string, mixed>}> $shapes */
    $shapes = $processor->resources([$this->collection], $options);
    /** @var array<int, array{sql: string}> $queries */
    $queries = $holder->getData()['read_model'] ?? [];

    return [
      $shapes[$this->collection]['collection'],
      \array_values(\array_filter(
        \array_column($queries, 'sql'),
        static fn (string $sql): bool => \str_contains($sql, 'COUNT(') && \preg_match('/FROM "?item"? /', $sql) === 1,
      )),
    ];
  }

  /**
   * @return array<string, mixed>
   */
  private function lastDelivery(): array {
    while ($this->pending() > 0) {
      $this->consumeOne();
    }

    $message = \array_last($this->publisher->messages);
    self::assertNotNull($message);

    return $message['data'];
  }

  private function assertEveryListedImageOpens(?string $token): void {
    [$items] = $this->answer(\sprintf('/api/feeds/%s/items', $this->collection), $token);
    [$rows] = $this->answer(\sprintf('/api/collection/%s/items', $this->collection), $token);
    $urls = [
      ...\array_column(\array_column(\array_column($items, 'resource'), 'media'), 'url'),
      ...\array_column($rows, 'url'),
    ];
    self::assertCount(\count($items) + \count($rows), $urls);

    foreach ($urls as $url) {
      self::assertIsString($url);
      $this->database();
      self::assertSame(200, $this->apiRequest('GET', \preg_replace('#^/image/#', '/api/image/', $url) ?? $url, $token), $url);
    }
  }

  private function tileCount(?string $token): mixed {
    [$rows] = $this->answer('/api/feeds/explore/items', $token);

    return \array_column(\array_column($rows, 'resource'), 'collection', 'id')[$this->collection]['itemCount'] ?? null;
  }

  private function tokenOf(string $actor): ?string {
    return match ($actor) {
      'owner' => $this->ownerToken,
      'nonOwner' => $this->nonOwnerToken,
      default => null,
    };
  }

  /**
   * @return array{0: list<mixed>, 1: mixed}
   */
  private function feed(?string $token, string $query = ''): array {
    return $this->listing(\sprintf('/api/feeds/%s/items%s', $this->collection, $query), $token);
  }

  /**
   * @return array{0: list<mixed>, 1: mixed}
   */
  private function listing(string $path, ?string $token): array {
    [$rows, $total] = $this->answer($path, $token);

    return [\array_column(\array_column($rows, 'resource'), 'id'), $total];
  }

  /**
   * @return array{0: list<mixed>, 1: mixed}
   */
  private function page(?string $token, string $query = ''): array {
    [$rows, $total] = $this->answer(\sprintf('/api/collection/%s/items%s', $this->collection, $query), $token);

    return [\array_column($rows, 'itemId'), $total];
  }

  /**
   * @return array{0: list<array<string, mixed>>, 1: mixed}
   */
  private function answer(string $path, ?string $token): array {
    $this->database();
    /** @var array{data: list<array<string, mixed>>, meta: array<string, mixed>} $payload */
    $payload = $this->read($path, $token);

    return [$payload['data'], $payload['meta']['total'] ?? null];
  }
}
