<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Service\Upload\Stage;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Feed\Application\Service\Membership;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Media\Application\Service\MediaTagAssigner;
use Slink\Media\Application\Service\Upload\Stage\CommitUploadStage;
use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Image\Domain\Exception\DuplicateImageException;
use Slink\Media\Domain\Exception\UnauthorizedTagAccessException;
use Slink\Image\Domain\Specification\ImageDuplicateSpecification;
use Slink\Media\Domain\Specification\DuplicateSpecificationInterface;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Domain\ValueObject\Image;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Exception\Date\DateTimeException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Tests\Support\ExploreSeams;
use Tests\Support\MemoryProvider;
use Tests\Unit\Slink\Media\Application\Service\Upload\UploadContextFactoryTrait;

class CommitUploadStageTest extends TestCase {
  use ExploreSeams;
  use UploadContextFactoryTrait;

  private function storage(StoreInterface $images): StorageInterface {
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('images')->willReturn($images);

    return $storage;
  }

  /**
   * @throws Exception
   * @throws DateTimeException
   */
  private function describedContext(?ID $userId = null): UploadContext {
    $file = $this->createStub(File::class);
    $file->method('getPathname')->willReturn('/tmp/test.webp');

    return $this
      ->uploadContext($file, userId: $userId ?? ID::generate(), description: 'desc')
      ->withDescribed(
        Key::parse('123.webp'),
        new MediaMetadata(512, 'image/webp', new Image(800, 600), 'hash'),
      )
      ->withVisibility(true)
      ->withCollections([$this->loadedCollection()]);
  }

  private function loadedCollection(): Feed {
    return Feed::collection(ID::generate()->toString());
  }

  /**
   * @throws Exception
   */
  private function membership(?ItemRepositoryInterface $items = null): Membership {
    $resources = $this->createStub(ResourceRepositoryInterface::class);
    $resources->method('findById')->willReturnCallback(
      static fn (string $id): ResourceView => new ResourceView($id, ResourceType::Image, null, 0, DateTime::now()),
    );

    $access = $this->createStub(AuthorizationCheckerInterface::class);
    $access->method('isGranted')->willReturn(true);

    return new Membership(
      $items ?? $this->createStub(ItemRepositoryInterface::class),
      $resources,
      $access,
    );
  }

  /**
   * @throws Exception
   * @throws DateTimeException
   */
  #[Test]
  public function itExecutesSideEffectsInSafeOrder(): void {
    $calls = [];

    $tagAssigner = $this->createMock(MediaTagAssigner::class);
    $tagAssigner->expects($this->once())->method('assign')->willReturnCallback(static function () use (&$calls): void {
      $calls[] = 'tags';
    });

    $images = $this->createMock(StoreInterface::class);
    $images->expects($this->once())->method('put')->with(Key::parse('123.webp'))->willReturnCallback(static function () use (&$calls): void {
      $calls[] = 'storage';
    });
    $storage = $this->storage($images);

    $mediaStore = $this->createMock(MediaStoreRepositoryInterface::class);
    $mediaStore->expects($this->once())->method('store')->willReturnCallback(static function () use (&$calls): void {
      $calls[] = 'store';
    });

    $items = $this->createMock(ItemRepositoryInterface::class);
    $items->expects($this->exactly(2))->method('add')->willReturnCallback(static function (Item $item) use (&$calls): void {
      $calls[] = $item->getRoot()->getType()->value;
    });

    $stage = new CommitUploadStage($this->createStub(DuplicateSpecificationInterface::class), $tagAssigner, $storage, $mediaStore, $this->membership($items), $this->explore($items));

    $stage->process($this->describedContext());

    $this->assertSame(['tags', 'storage', 'store', 'explore', 'collection'], $calls);
  }

  /**
   * @throws Exception
   * @throws DateTimeException
   */
  #[Test]
  #[Group('sc-1607')]
  public function itAddsTheImageToEachLoadedCollection(): void {
    $stored = [];

    $items = $this->createMock(ItemRepositoryInterface::class);
    $items->expects($this->exactly(2))->method('add')->willReturnCallback(
      static function (Item $item) use (&$stored): void {
        $stored[] = $item->getRoot()->getUuid();
      },
    );

    $stage = new CommitUploadStage(
      $this->createStub(DuplicateSpecificationInterface::class),
      $this->createStub(MediaTagAssigner::class),
      $this->createStub(StorageInterface::class),
      $this->createStub(MediaStoreRepositoryInterface::class),
      $this->membership($items),
      $this->explore(),
    );

    $first = $this->loadedCollection();
    $second = $this->loadedCollection();
    $stage->process($this->describedContext()->withCollections([$first, $second]));

    $this->assertSame(
      [$first->getUuid(), $second->getUuid()],
      $stored,
    );
  }

  /**
   * @throws Exception
   * @throws DateTimeException
   */
  #[Test]
  public function itAbortsBeforeStorageWhenTagAuthorizationFails(): void {
    $userId = ID::generate();
    $tagAssigner = $this->createMock(MediaTagAssigner::class);
    $tagAssigner->expects($this->once())->method('assign')->willThrowException(
      new UnauthorizedTagAccessException(ID::generate(), $userId),
    );

    $images = $this->createMock(StoreInterface::class);
    $images->expects($this->never())->method('put');
    $storage = $this->storage($images);

    $mediaStore = $this->createMock(MediaStoreRepositoryInterface::class);
    $mediaStore->expects($this->never())->method('store');

    $items = $this->createMock(ItemRepositoryInterface::class);
    $items->expects($this->never())->method('add');

    $stage = new CommitUploadStage($this->createStub(DuplicateSpecificationInterface::class), $tagAssigner, $storage, $mediaStore, $this->membership($items), $this->explore($items));

    $this->expectException(UnauthorizedTagAccessException::class);

    $stage->process($this->describedContext($userId));
  }

  /**
   * @throws Exception
   * @throws DateTimeException
   */
  #[Test]
  public function itAbortsBeforeStoreWhenStorageFails(): void {
    $images = $this->createMock(StoreInterface::class);
    $images->expects($this->once())->method('put')->willThrowException(new \RuntimeException('disk full'));
    $storage = $this->storage($images);

    $mediaStore = $this->createMock(MediaStoreRepositoryInterface::class);
    $mediaStore->expects($this->never())->method('store');

    $items = $this->createMock(ItemRepositoryInterface::class);
    $items->expects($this->never())->method('add');

    $stage = new CommitUploadStage(
      $this->createStub(DuplicateSpecificationInterface::class),
      $this->createStub(MediaTagAssigner::class),
      $storage,
      $mediaStore,
      $this->membership($items),
      $this->explore($items),
    );

    $this->expectException(\RuntimeException::class);

    $stage->process($this->describedContext());
  }

  /**
   * @throws Exception
   * @throws DateTimeException
   */
  #[Test]
  public function itWithdrawsTheStoredFileWithoutLoadingItWhenTheDatabaseFails(): void {
    $images = $this->createMock(StoreInterface::class);
    $images->expects($this->never())->method('read');
    $images->expects($this->once())->method('delete')->with(Key::parse('123.webp'));

    $mediaStore = $this->createStub(MediaStoreRepositoryInterface::class);
    $mediaStore->method('store')->willThrowException(new \RuntimeException('database busy'));

    $stage = new CommitUploadStage(
      $this->createStub(DuplicateSpecificationInterface::class),
      $this->createStub(MediaTagAssigner::class),
      $this->storage($images),
      $mediaStore,
      $this->membership(),
      $this->explore(),
    );

    $this->expectExceptionMessage('database busy');

    $stage->process($this->describedContext());
  }

  /**
   * @throws Exception
   * @throws DateTimeException
   */
  #[Test]
  public function itAbortsBeforeAnySideEffectWhenDuplicateDetected(): void {
    $existing = $this->createStub(MediaView::class);

    $duplicateSpec = $this->createMock(DuplicateSpecificationInterface::class);
    $context = $this->describedContext();
    $duplicateSpec->expects($this->once())->method('ensureNoDuplicate')->with($context->metadata())->willThrowException(new DuplicateImageException($existing));

    $tagAssigner = $this->createMock(MediaTagAssigner::class);
    $tagAssigner->expects($this->never())->method('assign');

    $images = $this->createMock(StoreInterface::class);
    $images->expects($this->never())->method('put');
    $storage = $this->storage($images);

    $mediaStore = $this->createMock(MediaStoreRepositoryInterface::class);
    $mediaStore->expects($this->never())->method('store');

    $items = $this->createMock(ItemRepositoryInterface::class);
    $items->expects($this->never())->method('add');

    $stage = new CommitUploadStage($duplicateSpec, $tagAssigner, $storage, $mediaStore, $this->membership($items), $this->explore($items));

    $this->expectException(DuplicateImageException::class);

    $stage->process($context);
  }

  /**
   * @throws Exception
   * @throws DateTimeException
   */
  #[Test]
  public function itRefusesAnImageTheSameUserAlreadyUploaded(): void {
    $userId = ID::generate();
    $repository = $this->createMock(MediaRepositoryInterface::class);
    $repository->expects($this->once())
      ->method('findBySha1Hash')
      ->with('hash', $userId)
      ->willReturn($this->createStub(MediaView::class));

    $mediaStore = $this->createMock(MediaStoreRepositoryInterface::class);
    $mediaStore->expects($this->never())->method('store');

    $stage = new CommitUploadStage(
      new ImageDuplicateSpecification($repository, new MemoryProvider(['media.enableDeduplication' => true])),
      $this->createStub(MediaTagAssigner::class),
      $this->createStub(StorageInterface::class),
      $mediaStore,
      $this->membership(),
      $this->explore(),
    );

    $this->expectException(DuplicateImageException::class);

    $stage->process($this->describedContext($userId));
  }
}
