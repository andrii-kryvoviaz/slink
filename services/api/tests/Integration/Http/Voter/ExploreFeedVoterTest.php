<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Voter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Resource\Domain\Resource;
use Tests\Integration\Http\DrivesExplore;

#[Group('sc-1720')]
final class ExploreFeedVoterTest extends AccessTestCase {
  use AsksFeedAccess;
  use DrivesExplore;

  private const array ACTORS = ['owner', 'nonOwner', 'admin', 'guest'];

  protected function setUp(): void {
    parent::setUp();

    $this->bootActors();
    $this->bootAdministrator();
  }

  /**
   * @return iterable<string, array{string, bool, array<string, list<FeedAccess>>}>
   */
  public static function rules(): iterable {
    $everything = ['owner' => [FeedAccess::Add, FeedAccess::Remove], 'nonOwner' => [], 'admin' => [FeedAccess::Remove], 'guest' => []];

    yield 'image, manual' => ['image', false, $everything];
    yield 'image, automatic' => ['image', true, [...$everything, 'owner' => [FeedAccess::Add]]];
    yield 'collection, manual' => ['collection', false, $everything];
    yield 'collection, automatic' => ['collection', true, $everything];
  }

  /**
   * @param array<string, list<FeedAccess>> $expected
   */
  #[Test]
  #[DataProvider('rules')]
  public function exploreIsChangedByTheOwnerOfTheResourceAndClearedByAnAdmin(string $type, bool $automatic, array $expected): void {
    $resource = match ($type) {
      'image' => $this->imageResource($this->uploadImage($this->ownerToken, true)),
      default => $this->collectionResource($this->createCollection($this->ownerToken)),
    };
    $this->allowOnlyPublicImages($automatic);

    self::assertSame($expected, $this->allowed($this->exploreFeed(), $resource));
  }

  #[Test]
  #[TestWith([false])]
  #[TestWith([true])]
  public function onlyAnAdminRemovesAnImageWithoutAnOwner(bool $automatic): void {
    $imageId = $this->uploadImage($this->ownerToken, true);
    $this->removeOwner($imageId);
    $this->allowOnlyPublicImages($automatic);

    self::assertSame(
      ['owner' => [], 'nonOwner' => [], 'admin' => [FeedAccess::Remove], 'guest' => []],
      $this->allowed($this->exploreFeed(), $this->imageResource($imageId)),
    );
  }

  #[Test]
  public function theRightsOfAnAdminOnExploreDoNotReachACollectionFeed(): void {
    $collectionId = $this->createCollection($this->ownerToken);
    $resource = $this->imageResource($this->uploadImage($this->ownerToken, true));

    self::assertSame([FeedAccess::Remove], $this->allowed($this->exploreFeed(), $resource)['admin']);
    self::assertSame([], $this->allowed($collectionId, $resource)['admin']);
  }

  private function exploreFeed(): string {
    $feedId = $this->explore()->fetchOne("SELECT uuid FROM feed WHERE type = 'explore'");
    self::assertIsString($feedId);

    return $feedId;
  }

  /**
   * @return array<string, list<FeedAccess>>
   */
  private function allowed(string $feedId, Resource $resource): array {
    $allowed = [];

    foreach (self::ACTORS as $actor) {
      $allowed[$actor] = [];

      foreach ([[FeedAccess::Add, $resource], [FeedAccess::Remove, $resource], [FeedAccess::Arrange, null]] as [$case, $subject]) {
        if ($this->allows($actor, $case, $this->feedContext($feedId, $subject))) {
          $allowed[$actor][] = $case;
        }
      }
    }

    return $allowed;
  }
}
