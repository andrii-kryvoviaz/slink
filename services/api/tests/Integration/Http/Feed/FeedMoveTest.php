<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Tests\Integration\Http\DrivesContracts;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

#[Group('sc-1221')]
final class FeedMoveTest extends HttpTestCase {
  use DrivesContracts;
  use DrivesFeeds;

  private string $ownerToken = '';
  private string $nonOwnerToken = '';
  private string $collection = '';

  /** @var array<string, string> */
  private array $images = [];

  protected function setUp(): void {
    parent::setUp();

    $this->createUser('feed-move-owner@local.test', 'feedmoveowner', self::PASSWORD);
    $this->createUser('feed-move-non-owner@local.test', 'feedmovenonowner', self::PASSWORD);
    $this->ownerToken = $this->login('feedmoveowner', self::PASSWORD);
    $this->nonOwnerToken = $this->login('feedmovenonowner', self::PASSWORD);
    $this->collection = $this->createCollection($this->ownerToken);

    foreach (['a', 'b', 'c', 'd'] as $name) {
      $this->images[$name] = $this->uploadImage($this->ownerToken, false);
    }
  }

  private function fill(): void {
    $this->added($this->ownerToken, $this->collection, ...\array_values($this->images));
  }

  private function item(string $name): string {
    return $this->itemOf($this->collection, $this->images[$name]);
  }

  /**
   * @return list<string>
   */
  private function names(): array {
    $names = \array_flip($this->images);

    return \array_map(
      static function (array $item) use ($names): string {
        if ($item['resource_id'] === null) {
          return 'group';
        }

        return $names[(string) $item['resource_id']];
      },
      $this->items($this->collection),
    );
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  private function byItem(): array {
    return \array_column($this->everyItem(), null, 'uuid');
  }

  private function assertOnlyMoved(string $name, string $relation, string $anchor): void {
    $moved = $this->item($name);
    $before = $this->byItem();

    $this->assertSucceeded($this->moveItem($this->ownerToken, $this->collection, $moved, [$relation => $this->item($anchor)]));

    $after = $this->byItem();
    self::assertNotSame($before[$moved]['position'], $after[$moved]['position']);
    unset($before[$moved]['position'], $after[$moved]['position']);
    self::assertSame($before, $after);
  }

  /**
   * @param list<string> $expected
   */
  #[Test]
  #[TestWith(['a', 'before', 'b', ['d', 'c', 'a', 'b']])]
  #[TestWith(['d', 'after', 'b', ['c', 'b', 'd', 'a']])]
  #[TestWith(['a', 'before', 'd', ['a', 'd', 'c', 'b']])]
  #[TestWith(['d', 'after', 'a', ['c', 'b', 'a', 'd']])]
  public function movingAnItemChangesOneRow(string $name, string $relation, string $anchor, array $expected): void {
    $this->fill();

    $this->assertOnlyMoved($name, $relation, $anchor);

    self::assertSame($expected, $this->names());
  }

  #[Test]
  public function movingIntoTheSmallestGapThatStillHoldsAFloatChangesOneRow(): void {
    $this->fill();
    $this->placeAt($this->item('d'), '6.0');
    $this->placeAt($this->item('c'), '1.0 + 4.440892098500626e-16');
    $this->placeAt($this->item('b'), '1.0');
    $this->placeAt($this->item('a'), '0.25');

    $this->assertOnlyMoved('a', 'before', 'b');

    self::assertSame(['d', 'c', 'a', 'b'], $this->names());
  }

  #[Test]
  #[TestWith(['before', 'b'])]
  #[TestWith(['after', 'c'])]
  public function movingWhereNoFloatFitsRenumbersTheWholeCollectionInItsOrder(string $relation, string $anchor): void {
    $this->fill();
    $group = $this->seedGroup($this->collection);
    $grouped = [
      'e' => $this->uploadImage($this->ownerToken, false),
      'f' => $this->uploadImage($this->ownerToken, false),
    ];
    $this->images += $grouped;
    $this->added($this->ownerToken, $this->collection, ...\array_values($grouped));

    foreach ($grouped as $imageId) {
      $this->putIntoGroup($group, $this->collection, $imageId);
    }

    $groupItem = (string) $this->database()->fetchOne('SELECT uuid FROM item WHERE group_id = ?', [$group]);
    $this->placeAt($this->item('d'), '6.0');
    $this->placeAt($groupItem, '5.0');
    $this->placeAt($this->item('e'), '4.75');
    $this->placeAt($this->item('c'), '1.0 + 2.220446049250313e-16');
    $this->placeAt($this->item('b'), '1.0');
    $this->placeAt($this->item('f'), '0.5');
    $this->placeAt($this->item('a'), '0.25');
    self::assertSame(['d', 'group', 'e', 'c', 'b', 'f', 'a'], $this->names(), 'Precondition: seeded order.');

    $this->assertSucceeded($this->moveItem(
      $this->ownerToken,
      $this->collection,
      $this->item('a'),
      [$relation => $this->item($anchor)],
    ));

    self::assertSame(['d', 'group', 'e', 'c', 'a', 'b', 'f'], $this->names());
    self::assertCount(7, \array_unique(\array_column($this->items($this->collection), 'position')));
  }

  #[Test]
  public function renumberingKeepsAMoveThatEndsOnThePositionItStartedFrom(): void {
    $this->fill();
    $this->placeAt($this->item('d'), '6.0');
    $this->placeAt($this->item('a'), '1.5');
    $this->placeAt($this->item('c'), '1.0 + 2.220446049250313e-16');
    $this->placeAt($this->item('b'), '1.0');
    self::assertSame(['d', 'a', 'c', 'b'], $this->names(), 'Precondition: seeded order.');

    $this->assertSucceeded($this->moveItem($this->ownerToken, $this->collection, $this->item('a'), ['before' => $this->item('b')]));

    self::assertSame(['d', 'c', 'a', 'b'], $this->names());
  }

  #[Test]
  #[RunInSeparateProcess]
  public function renumberingLeavesLoadedMediaAsItIs(): void {
    self::assertTrue(new \ReflectionClass(MediaMetadata::class)->isReadOnly(), 'Precondition: readonly is enforced.');
    $this->fill();
    $this->placeAt($this->item('d'), '6.0');
    $this->placeAt($this->item('a'), '1.5');
    $this->placeAt($this->item('c'), '1.0 + 2.220446049250313e-16');
    $this->placeAt($this->item('b'), '1.0');
    $this->assertSucceeded($this->moveItem($this->ownerToken, $this->collection, $this->item('a'), ['before' => $this->item('b')]));
    self::assertSame(['d', 'c', 'a', 'b'], $this->names());

    $this->placeAt($this->item('b'), '0.5');
    [$moved, $anchor] = [$this->item('a'), $this->item('b')];
    $connection = $this->database();
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);
    /** @var MediaRepositoryInterface $media */
    $media = static::getContainer()->get(MediaRepositoryInterface::class);
    /** @var ItemRepositoryInterface $items */
    $items = static::getContainer()->get(ItemRepositoryInterface::class);
    $loaded = $media->findByIds(\array_values($this->images));
    self::assertCount(4, $loaded);
    $anchorItem = $items->findById($this->collection, $anchor);
    $movedItem = $items->findById($this->collection, $moved);
    self::assertNotNull($anchorItem);
    self::assertNotNull($movedItem);
    $connection->executeStatement("UPDATE media SET description = 'changed behind the loaded media'");

    $items->renumber($anchorItem, $movedItem);

    self::assertSame(1.0, $anchorItem->getPosition()->value);

    foreach ($loaded as $view) {
      self::assertTrue($entityManager->contains($view));
      self::assertSame('', $view->getDescription());
    }
  }

  /**
   * @param list<int> $statuses
   */
  #[Test]
  #[TestWith(['nonOwner', 'own', 'own', [403]])]
  #[TestWith(['guest', 'own', 'own', [401]])]
  #[TestWith(['owner', 'own', 'elsewhere', [400, 404]])]
  #[TestWith(['owner', 'elsewhere', 'own', [400, 404]])]
  #[TestWith(['owner', 'own', 'unknown', [400, 404]])]
  #[TestWith(['owner', 'unknown', 'own', [400, 404]])]
  public function aRefusedMoveWritesNothing(string $actor, string $moved, string $anchor, array $statuses): void {
    $this->fill();
    $other = $this->createCollection($this->ownerToken);
    $this->added($this->ownerToken, $other, $this->images['a']);
    $elsewhere = $this->itemOf($other, $this->images['a']);
    $items = [
      'moved' => ['own' => $this->item('a'), 'elsewhere' => $elsewhere, 'unknown' => self::UNKNOWN_ID],
      'anchor' => ['own' => $this->item('c'), 'elsewhere' => $elsewhere, 'unknown' => self::UNKNOWN_ID],
    ];
    $token = ['owner' => $this->ownerToken, 'nonOwner' => $this->nonOwnerToken, 'guest' => null][$actor];
    $before = $this->everyItem();

    self::assertContains(
      $this->moveItem($token, $this->collection, $items['moved'][$moved], ['before' => $items['anchor'][$anchor]]),
      $statuses,
    );
    self::assertSame($before, $this->everyItem());
  }
}
