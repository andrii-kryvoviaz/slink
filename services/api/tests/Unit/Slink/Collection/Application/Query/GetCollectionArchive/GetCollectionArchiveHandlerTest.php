<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Collection\Application\Query\GetCollectionArchive;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Slink\Collection\Application\Query\GetCollectionArchive\GetCollectionArchiveHandler;
use Slink\Collection\Application\Query\GetCollectionArchive\GetCollectionArchiveQuery;
use Slink\Collection\Domain\Repository\CollectionItemRepositoryInterface;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Domain\Service\CollectionArchiveWriterInterface;
use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Shared\Domain\Archive\ArchiveFormat;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class GetCollectionArchiveHandlerTest extends TestCase {
  #[Test]
  public function itReturnsNullForMissingOrInaccessibleCollections(): void {
    $collections = $this->createStub(CollectionRepositoryInterface::class);
    $items = $this->createMock(CollectionItemRepositoryInterface::class);
    $items->expects(self::never())->method('getOwnedImageFiles');
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $writer = $this->createMock(CollectionArchiveWriterInterface::class);
    $writer->expects(self::never())->method('prepare');
    $handler = new GetCollectionArchiveHandler($collections, $items, $access, $writer);
    self::assertNull($handler(new GetCollectionArchiveQuery('missing')));

    $collections = $this->createStub(CollectionRepositoryInterface::class);
    $collections->method('findById')->willReturn($this->createStub(CollectionView::class));
    $access->method('isGranted')->willReturn(false);
    self::assertNull((new GetCollectionArchiveHandler($collections, $items, $access, $writer))(new GetCollectionArchiveQuery('private')));
  }

  #[Test]
  public function itPreparesAnArchiveFromOrderedImageFiles(): void {
    $collection = $this->createStub(CollectionView::class);
    $collection->method('getName')->willReturn('Summer trip');
    $collections = $this->createStub(CollectionRepositoryInterface::class);
    $collections->method('findById')->willReturn($collection);
    $items = $this->createMock(CollectionItemRepositoryInterface::class);
    $files = [
      ['fileName' => 'second.png', 'size' => 28],
      ['fileName' => 'first.jpg', 'size' => 14],
    ];
    $items->expects(self::once())->method('getOwnedImageFiles')->with('collection-id')->willReturn($files);
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(true);

    $prepared = new PreparedCollectionArchive('Summer trip', ArchiveFormat::Zip, 150, static function (): void {});
    $writer = $this->createMock(CollectionArchiveWriterInterface::class);
    $writer->expects(self::once())->method('prepare')
      ->with(self::equalTo(new CollectionArchive('Summer trip', $files)))
      ->willReturn($prepared);

    $handler = new GetCollectionArchiveHandler($collections, $items, $access, $writer);
    self::assertSame($prepared, $handler(new GetCollectionArchiveQuery('collection-id')));
  }

  #[Test]
  public function itReturnsNullForAnEmptyCollection(): void {
    $collections = $this->createStub(CollectionRepositoryInterface::class);
    $collections->method('findById')->willReturn($this->createStub(CollectionView::class));
    $items = $this->createStub(CollectionItemRepositoryInterface::class);
    $items->method('getOwnedImageFiles')->willReturn([]);
    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(true);
    $writer = $this->createMock(CollectionArchiveWriterInterface::class);
    $writer->expects(self::never())->method('prepare');
    self::assertNull((new GetCollectionArchiveHandler($collections, $items, $access, $writer))(new GetCollectionArchiveQuery('empty')));
  }
}
