<?php

declare(strict_types=1);

namespace Slink\Tag\Infrastructure\ReadModel\Projection;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\NonUniqueResultException;
use Slink\Image\Domain\Event\ImageWasTagged;
use Slink\Image\Domain\Event\ImageTagsWereReassigned;
use Slink\Image\Domain\Event\ImageWasUntagged;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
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
    private readonly ImageRepositoryInterface $imageRepository,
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
  public function handleImageWasTagged(ImageWasTagged $event): void {
    $imageView = $this->entityManager->getReference(ImageView::class, $event->imageId->toString());
    $tagView = $this->entityManager->getReference(TagView::class, $event->tagId->toString());

    if ($imageView instanceof ImageView && $tagView instanceof TagView) {
      $imageView->getResource()->addTag($tagView);
      $imageView->touch();
      $this->imageRepository->add($imageView);
    }
  }

  /**
   * @throws NonUniqueResultException
   * @throws NotFoundException
   * @throws ORMException
   */
  public function handleImageWasUntagged(ImageWasUntagged $event): void {
    $imageView = $this->entityManager->getReference(ImageView::class, $event->imageId->toString());
    $tagView = $this->entityManager->getReference(TagView::class, $event->tagId->toString());

    if ($imageView instanceof ImageView && $tagView instanceof TagView) {
      $imageView->getResource()->removeTag($tagView);
      $imageView->touch();
      $this->imageRepository->add($imageView);
    }
  }

  public function handleImageTagsWereReassigned(ImageTagsWereReassigned $event): void {
    $imageView = $this->entityManager->getReference(ImageView::class, $event->imageId->toString());

    if (!$imageView instanceof ImageView) {
      return;
    }

    $imageView->getResource()->clearTags();
    $imageView->touch();

    foreach ($event->tags->getTags() as $tagId) {
      $tagView = $this->entityManager->getReference(TagView::class, $tagId->toString());
      if ($tagView instanceof TagView) {
        $imageView->getResource()->addTag($tagView);
      }
    }

    $this->imageRepository->add($imageView);
  }
}
