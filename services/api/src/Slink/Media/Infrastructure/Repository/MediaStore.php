<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\Repository;

use EventSauce\EventSourcing\MessageDispatcher;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\DataStructures\HashMap;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractViewBackedStore;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;

/**
 * @extends AbstractViewBackedStore<Media, MediaView>
 */
final class MediaStore extends AbstractViewBackedStore implements MediaStoreRepositoryInterface {
  public function __construct(
    MessageDispatcher $messageDispatcher,
    private readonly MediaRepositoryInterface $mediaRepository,
  ) {
    parent::__construct($messageDispatcher);
  }

  protected function findRootView(ID $id): object {
    return $this->mediaRepository->oneById($id->toString());
  }

  protected function hydrate(object $view): object {
    return Media::fromView($view, $this->tagIds($view));
  }

  public function get(ID $id): Media {
    return $this->retrieve($id);
  }

  public function getByIds(array $ids): HashMap {
    $map = new HashMap();

    foreach ($this->mediaRepository->findByIds($ids) as $view) {
      $map->set($view->getUuid(), $this->hydrate($view));
    }

    return $map;
  }

  public function store(Media $media): void {
    $this->persist($media);
  }

  public function flush(): void {
    $this->mediaRepository->flush();
  }

  /**
   * @return list<ID>
   */
  private function tagIds(MediaView $view): array {
    return \array_values(\array_map(
      static fn (TagView $tag): ID => ID::fromString($tag->getUuid()),
      $view->getTags()->toArray(),
    ));
  }
}
