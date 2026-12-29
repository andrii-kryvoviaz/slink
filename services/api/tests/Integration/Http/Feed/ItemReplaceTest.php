<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Feed;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Slink\Feed\Domain\Event\CollectionsWereChanged;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Tests\Integration\Http\DrivesFeeds;
use Tests\Integration\Http\HttpTestCase;

final class ItemReplaceTest extends HttpTestCase {
  use DrivesFeeds;

  private string $token = '';
  private string $image = '';

  protected function setUp(): void {
    parent::setUp();

    $this->token = $this->actor('owner');
    $this->image = $this->uploadImage($this->token, false);
  }

  #[Test]
  public function theRowIsTheOneDoctrineWrites(): void {
    $collection = $this->createCollection($this->token);
    $this->database();
    $item = $this->item($collection);
    $this->repository()->replace([], [$item]);
    $written = $this->stored();
    self::assertCount(1, $written);

    $this->repository()->replace([$item], []);
    self::assertSame([], $this->stored());
    $this->repository()->add($item);
    $this->entityManager()->flush();

    self::assertSame($written, $this->stored());
  }

  #[Test]
  public function theChangedCollectionsAreAnnouncedOnce(): void {
    $left = $this->createCollection($this->token);
    $joined = $this->createCollection($this->token);
    $this->added($this->token, $left, $this->image);
    $this->database();
    $announced = [];
    /** @var EventDispatcherInterface $events */
    $events = static::getContainer()->get(EventDispatcherInterface::class);
    $events->addListener(CollectionsWereChanged::class, static function (CollectionsWereChanged $event) use (&$announced): void {
      $announced[] = $event->ids;
    });
    $leaving = $this->repository()->findByResource($left, $this->image);
    self::assertNotNull($leaving);

    $this->repository()->replace([$leaving], [$this->item($joined)]);

    self::assertSame([[$left, $joined]], $announced);
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function stored(): array {
    return $this->entityManager()->getConnection()->fetchAllAssociative('SELECT * FROM item');
  }

  private function item(string $collection): Item {
    /** @var FeedRepositoryInterface $feeds */
    $feeds = static::getContainer()->get(FeedRepositoryInterface::class);
    /** @var ResourceRepositoryInterface $resources */
    $resources = static::getContainer()->get(ResourceRepositoryInterface::class);
    $resource = $resources->findById($this->image);
    self::assertNotNull($resource);

    return Item::in($feeds->oneById($collection), $resource);
  }

  private function repository(): ItemRepositoryInterface {
    /** @var ItemRepositoryInterface $items */
    $items = static::getContainer()->get(ItemRepositoryInterface::class);

    return $items;
  }

  private function entityManager(): EntityManagerInterface {
    /** @var EntityManagerInterface $entityManager */
    $entityManager = static::getContainer()->get(EntityManagerInterface::class);

    return $entityManager;
  }
}
