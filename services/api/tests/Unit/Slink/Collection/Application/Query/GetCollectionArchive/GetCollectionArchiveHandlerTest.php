<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Collection\Application\Query\GetCollectionArchive;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Application\Query\GetCollectionArchive\GetCollectionArchiveHandler;
use Slink\Collection\Application\Query\GetCollectionArchive\GetCollectionArchiveQuery;
use Slink\Collection\Domain\Repository\CollectionItemRepositoryInterface;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class GetCollectionArchiveHandlerTest extends TestCase {
  #[Test]
  public function itReturnsNullForMissingOrInaccessibleCollections(): void {
    $collections = $this->createStub(CollectionRepositoryInterface::class);
    $items = $this->createMock(CollectionItemRepositoryInterface::class);
    $items->expects(self::never())->method('getOwnedImageFileNames');
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $handler = new GetCollectionArchiveHandler($collections, $items, $access);
    self::assertNull($handler(new GetCollectionArchiveQuery('missing')));

    $collections = $this->createStub(CollectionRepositoryInterface::class);
    $collections->method('findById')->willReturn($this->createStub(CollectionView::class));
    $access->method('isGranted')->willReturn(false);
    self::assertNull((new GetCollectionArchiveHandler($collections, $items, $access))(new GetCollectionArchiveQuery('private')));
  }

  #[Test]
  public function itBuildsAnArchiveFromOrderedFileNames(): void {
    $collection = $this->createStub(CollectionView::class);
    $collection->method('getName')->willReturn('Summer trip');
    $collections = $this->createStub(CollectionRepositoryInterface::class);
    $collections->method('findById')->willReturn($collection);
    $items = $this->createMock(CollectionItemRepositoryInterface::class);
    $items->expects(self::once())->method('getOwnedImageFileNames')->with('collection-id')
      ->willReturn(['second.png', 'first.jpg']);
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(true);

    $archive = (new GetCollectionArchiveHandler($collections, $items, $access))(new GetCollectionArchiveQuery('collection-id'));
    self::assertNotNull($archive);
    self::assertSame('Summer trip', $archive->getName());
    self::assertSame(['1-second.png', '2-first.jpg'], array_map(
      static fn ($entry): string => $entry->getArchiveFileName(),
      $archive->getEntries(),
    ));
  }

  #[Test]
  public function itReturnsNullForAnEmptyCollection(): void {
    $collections = $this->createStub(CollectionRepositoryInterface::class);
    $collections->method('findById')->willReturn($this->createStub(CollectionView::class));
    $items = $this->createStub(CollectionItemRepositoryInterface::class);
    $items->method('getOwnedImageFileNames')->willReturn([]);
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(true);
    self::assertNull((new GetCollectionArchiveHandler($collections, $items, $access))(new GetCollectionArchiveQuery('empty')));
  }
}
