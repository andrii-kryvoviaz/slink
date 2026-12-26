<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload\Stage;

use Slink\Feed\Application\Service\Explore;
use Slink\Feed\Application\Service\Membership;
use Slink\Media\Application\Service\MediaTagAssigner;
use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Domain\Specification\DuplicateSpecificationInterface;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Throwable;

#[AsTaggedItem(priority: UploadPhase::Persist->value)]
final readonly class CommitUploadStage implements UploadStageInterface {
  public function __construct(
    private DuplicateSpecificationInterface $duplicates,
    private MediaTagAssigner $tagAssigner,
    private StorageInterface $storage,
    private MediaStoreRepositoryInterface $mediaStore,
    private Membership $membership,
    private Explore $explore,
  ) {
  }

  public function appliesTo(ResourceType $type): bool {
    return true;
  }

  public function process(UploadContext $context): UploadContext {
    $this->duplicates->ensureNoDuplicate($context->metadata(), $context->userId());

    $media = Media::create(
      id: $context->id(),
      userId: $context->userId(),
      attributes: $context->attributes(),
      metadata: $context->metadata(),
      license: $context->license(),
    );

    $this->tagAssigner->assign($media, $context->tagIds(), $context->userId());

    $this->storage->images()->put($context->key(), $context->file());

    try {
      $this->persist($media, $context);
    } catch (Throwable $failure) {
      $this->storage->images()->delete($context->key());

      throw $failure;
    }

    return $context;
  }

  private function persist(Media $media, UploadContext $context): void {
    $this->mediaStore->store($media);

    if ($context->isPublic()) {
      $this->explore->add($context->id());
    }

    if ($context->userId() !== null) {
      foreach ($context->collections() as $collection) {
        $this->membership->add($collection, [$context->id()->toString()]);
      }
    }

    $this->mediaStore->flush();
  }
}
