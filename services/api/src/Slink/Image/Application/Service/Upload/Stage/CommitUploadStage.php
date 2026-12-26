<?php

declare(strict_types=1);

namespace Slink\Image\Application\Service\Upload\Stage;

use Slink\Feed\Application\Command\AddItems\AddItemsCommand;
use Slink\Feed\Application\Command\AddItems\AddItemsHandler;
use Slink\Feed\Application\Service\Explore;
use Slink\Media\Application\Service\MediaTagAssigner;
use Slink\Image\Application\Service\Upload\UploadContext;
use Slink\Image\Application\Service\Upload\UploadPhase;
use Slink\Image\Application\Service\Upload\UploadStageInterface;
use Slink\Image\Domain\Repository\ImageStoreRepositoryInterface;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Specification\DuplicateSpecificationInterface;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: UploadPhase::Persist->value)]
final readonly class CommitUploadStage implements UploadStageInterface {
  public function __construct(
    private DuplicateSpecificationInterface $duplicates,
    private MediaTagAssigner $tagAssigner,
    private StorageInterface $storage,
    private ImageStoreRepositoryInterface $imageRepository,
    private AddItemsHandler $addItems,
    private Explore $explore,
  ) {
  }

  public function process(UploadContext $context): UploadContext {
    $this->duplicates->ensureNoDuplicate($context->metadata(), $context->userId());

    $image = Media::create(
      id: $context->id(),
      userId: $context->userId(),
      attributes: $context->attributes(),
      metadata: $context->metadata(),
      license: $context->license(),
    );

    $this->tagAssigner->assign($image, $context->tagIds(), $context->userId());

    $this->storage->images()->put($context->key(), $context->file());

    $this->imageRepository->store($image);

    if ($context->isPublic()) {
      $this->explore->add($context->id());
    }

    $userId = $context->userId()?->toString();

    if ($userId === null) {
      return $context;
    }

    foreach ($context->collections() as $collection) {
      ($this->addItems)(new AddItemsCommand($collection->aggregateRootId()->toString(), [$context->id()->toString()]), $userId);
    }

    return $context;
  }
}
