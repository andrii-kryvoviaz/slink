<?php

declare(strict_types=1);

namespace Slink\Tag\Infrastructure\ReadModel\Projection;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\NonUniqueResultException;
use Slink\Media\Domain\Event\MediaTagsWereReassigned;
use Slink\Media\Domain\Event\MediaWasTagged;
use Slink\Media\Domain\Event\MediaWasUntagged;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractProjection;
use Slink\Tag\Domain\Event\TagWasCreated;
use Slink\Tag\Domain\Event\TagWasDeleted;
use Slink\Tag\Domain\Event\TagWasMoved;
use Slink\Tag\Domain\Repository\TagRepositoryInterface;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;
use Slink\User\Domain\Repository\UserRepositoryInterface;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final class TagProjection extends AbstractProjection {
  public function __construct(
    private readonly TagRepositoryInterface   $tagRepository,
    private readonly MediaRepositoryInterface $mediaRepository,
    private readonly UserRepositoryInterface  $userRepository,
    private readonly EntityManagerInterface   $entityManager
  ) {
  }

  /**
   * @throws NonUniqueResultException
   * @throws NotFoundException
   */
  public function handleTagWasCreated(TagWasCreated $event): void {
    $user = $this->userRepository->one($event->userId);

    $createdAt = $event->createdAt ?? DateTime::now();

    $tagView = new TagView(
      $event->id->toString(),
      $event->name->getValue(),
      $event->path->getValue(),
      $event->userId->toString(),
      $event->parentId?->toString(),
      $createdAt,
      $createdAt
    );

    $tagView->setUser($user);

    if ($event->parentId) {
      $parent = $this->tagRepository->oneById($event->parentId);
      $tagView->setParent($parent);
    }

    $this->tagRepository->add($tagView);
  }

  /**
   * @throws NonUniqueResultException
   * @throws NotFoundException
   */
  public function handleTagWasMoved(TagWasMoved $event): void {
    $tagView = $this->tagRepository->oneById($event->id);
    $oldPath = $tagView->getPath();
    $newParent = null;

    if ($event->newParentId) {
      $newParent = $this->tagRepository->oneById($event->newParentId);
    }

    if ($event->newPath === null) {
      throw new \LogicException('Missing new_path in TagWasMoved event payload.');
    }

    $newPath = $event->newPath->getValue();
    
    $currentParent = $tagView->getParent();
    if ($currentParent && (!$newParent || $currentParent->getUuid() !== $newParent->getUuid())) {
      $currentParent->removeChild($tagView);
    }

    if ($newParent) {
      $newParent->addChild($tagView);
    }

    $tagView->updateHierarchy(
      $newPath,
      $event->newParentId?->toString(),
      $newParent,
      $event->updatedAt,
    );

    $this->tagRepository->add($tagView);
    $this->tagRepository->updateDescendantPaths(
      $oldPath,
      $newPath,
      $event->updatedAt ?? DateTime::now(),
      ID::fromString($tagView->getUserId()),
    );
  }

  public function handleTagWasDeleted(TagWasDeleted $event): void {
    try {
      $tagView = $this->tagRepository->oneById($event->id);
      $this->tagRepository->remove($tagView);
    } catch (NotFoundException) {
    }
  }

  /**
   * @throws NonUniqueResultException
   * @throws NotFoundException
   * @throws ORMException
   */
  public function handleMediaWasTagged(MediaWasTagged $event): void {
    $mediaView = $this->entityManager->getReference(MediaView::class, $event->mediaId->toString());
    $tagView = $this->entityManager->getReference(TagView::class, $event->tagId->toString());

    if ($mediaView instanceof MediaView && $tagView instanceof TagView) {
      $mediaView->getResource()->addTag($tagView);
      $mediaView->touch();
      $this->mediaRepository->add($mediaView);
    }
  }

  /**
   * @throws NonUniqueResultException
   * @throws NotFoundException
   * @throws ORMException
   */
  public function handleMediaWasUntagged(MediaWasUntagged $event): void {
    $mediaView = $this->entityManager->getReference(MediaView::class, $event->mediaId->toString());
    $tagView = $this->entityManager->getReference(TagView::class, $event->tagId->toString());

    if ($mediaView instanceof MediaView && $tagView instanceof TagView) {
      $mediaView->getResource()->removeTag($tagView);
      $mediaView->touch();
      $this->mediaRepository->add($mediaView);
    }
  }

  public function handleMediaTagsWereReassigned(MediaTagsWereReassigned $event): void {
    $mediaView = $this->entityManager->getReference(MediaView::class, $event->mediaId->toString());

    if (!$mediaView instanceof MediaView) {
      return;
    }

    $mediaView->getResource()->clearTags();
    $mediaView->touch();

    foreach ($event->tags->getTags() as $tagId) {
      $tagView = $this->entityManager->getReference(TagView::class, $tagId->toString());
      if ($tagView instanceof TagView) {
        $mediaView->getResource()->addTag($tagView);
      }
    }

    $this->mediaRepository->add($mediaView);
  }
}
