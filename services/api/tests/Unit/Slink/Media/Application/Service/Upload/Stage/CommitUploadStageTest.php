<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Media\Application\Service\Upload\Stage;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Media\Application\Service\MediaTagAssigner;
use Slink\Media\Application\Service\Upload\Stage\CommitUploadStage;
use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Domain\Exception\DuplicateMediaException;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Domain\Specification\DuplicateSpecification;
use Slink\Media\Domain\Specification\DuplicateSpecificationInterface;
use Slink\Media\Domain\ValueObject\Dimensions;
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
use Slink\Tag\Domain\Exception\TagAccessDeniedException;
use Symfony\Component\HttpFoundation\File\File;
use Tests\Support\ExploreSeams;
use Tests\Support\MemoryProvider;
use Tests\Unit\Slink\Media\Application\Service\Upload\UploadContextFactoryTrait;

class CommitUploadStageTest extends TestCase {
  use ExploreSeams;
  use UploadContextFactoryTrait;

  private function storage(StoreInterface $images): StorageInterface {
    $storage = $this->createStub(StorageInterface::class);
    $storage->method('media')->willReturn($images);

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
        new MediaMetadata(512, 'image/webp', new Image(new Dimensions(800, 600)), 'hash'),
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
  private function resources(): ResourceRepositoryInterface {
    $resources = $this->createStub(ResourceRepositoryInterface::class);
    $resources->method('findById')->willReturnCallback(
      static fn (string $id): ResourceView => new ResourceView($id, ResourceType::Image, null, 0, DateTime::now()),
    );

    return $resources;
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

    $stage = new CommitUploadStage($this->createStub(DuplicateSpecificationInterface::class), $tagAssigner, $storage, $mediaStore, $this->resources(), $items, $this->explore($items));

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
      $this->resources(),
      $items,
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
      new TagAccessDeniedException(),
    );

    $images = $this->createMock(StoreInterface::class);
    $images->expects($this->never())->method('put');
    $storage = $this->storage($images);

    $mediaStore = $this->createMock(MediaStoreRepositoryInterface::class);
    $mediaStore->expects($this->never())->method('store');

    $items = $this->createMock(ItemRepositoryInterface::class);
    $items->expects($this->never())->method('add');

    $stage = new CommitUploadStage($this->createStub(DuplicateSpecificationInterface::class), $tagAssigner, $storage, $mediaStore, $this->resources(), $items, $this->explore($items));

    $this->expectException(TagAccessDeniedException::class);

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
      $this->resources(),
      $items,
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
      $this->resources(),
      $this->createStub(ItemRepositoryInterface::class),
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
  #[Group('sc-1023')]
  public function itLeavesNoFileBehindWhenItFails(): void {
    $stored = [];
    $files = $this->createStub(StoreInterface::class);
    $files->method('put')->willReturnCallback(static function (Key $key) use (&$stored): void {
      $stored[$key->toString()] = true;
    });
    $files->method('delete')->willReturnCallback(static function (Key $key) use (&$stored): void {
      unset($stored[$key->toString()]);
    });
    $mediaStore = $this->createStub(MediaStoreRepositoryInterface::class);
    $mediaStore->method('store')->willThrowException(new \RuntimeException('database busy'));

    try {
      $this->stageWith($files, $mediaStore)->process($this->describedContext());
      self::fail('The upload was accepted.');
    } catch (\RuntimeException $failure) {
      $this->assertSame('database busy', $failure->getMessage());
    }

    $this->assertSame([], $stored);
  }

  /**
   * @throws Exception
   */
  private function stageWith(StoreInterface $files, MediaStoreRepositoryInterface $mediaStore): CommitUploadStage {
    return new CommitUploadStage(
      $this->createStub(DuplicateSpecificationInterface::class),
      $this->createStub(MediaTagAssigner::class),
      $this->storage($files),
      $mediaStore,
      $this->resources(),
      $this->createStub(ItemRepositoryInterface::class),
      $this->explore(),
    );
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
    $duplicateSpec->expects($this->once())->method('ensureNoDuplicate')->with($context->metadata())->willThrowException(new DuplicateMediaException($existing));

    $tagAssigner = $this->createMock(MediaTagAssigner::class);
    $tagAssigner->expects($this->never())->method('assign');

    $images = $this->createMock(StoreInterface::class);
    $images->expects($this->never())->method('put');
    $storage = $this->storage($images);

    $mediaStore = $this->createMock(MediaStoreRepositoryInterface::class);
    $mediaStore->expects($this->never())->method('store');

    $items = $this->createMock(ItemRepositoryInterface::class);
    $items->expects($this->never())->method('add');

    $stage = new CommitUploadStage($duplicateSpec, $tagAssigner, $storage, $mediaStore, $this->resources(), $items, $this->explore($items));

    $this->expectException(DuplicateMediaException::class);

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
      new DuplicateSpecification($repository, new MemoryProvider(['media.enableDeduplication' => true])),
      $this->createStub(MediaTagAssigner::class),
      $this->createStub(StorageInterface::class),
      $mediaStore,
      $this->resources(),
      $this->createStub(ItemRepositoryInterface::class),
      $this->explore(),
    );

    $this->expectException(DuplicateMediaException::class);

    $stage->process($this->describedContext($userId));
  }
}
