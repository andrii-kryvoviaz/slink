<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\ReadModel\Projection;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Media\Domain\Event\MediaAttributesWasUpdated;
use Slink\Media\Domain\Event\MediaLicenseWasUpdated;
use Slink\Media\Domain\Event\MediaMetadataWasUpdated;
use Slink\Media\Domain\Event\MediaPosterWasUpdated;
use Slink\Media\Domain\Event\MediaWasCreated;
use Slink\Media\Domain\Event\MediaWasDeleted;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Infrastructure\ReadModel\Repository\ResourceRepository;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractProjection;
use Slink\User\Domain\Event\UserLicenseWasSynced;
use Slink\User\Infrastructure\ReadModel\View\UserView;

final class MediaProjection extends AbstractProjection {
  public function __construct(
    private readonly MediaRepositoryInterface $repository,
    private readonly EntityManagerInterface $em,
    private readonly ResourceRepository $resourceRepository,
  ) {
  }

  /**
   * @param MediaWasCreated $event
   * @return void
   */
  public function handleMediaWasCreated(MediaWasCreated $event): void {
    $resource = new ResourceView(
      $event->id->toString(),
      $event->type,
      $this->owner($event->userId),
      0,
      $event->createdAt,
    );
    $media = new MediaView($event->id->toString(), $resource, $event->attributes, $event->metadata);
    $media->setLicense($event->license);

    $this->resourceRepository->add($resource);
    $this->repository->add($media);
  }

  /**
   * @throws NotFoundException
   */
  public function handleMediaAttributesWasUpdated(MediaAttributesWasUpdated $event): void {
    $media = $this->repository->loaded($event->id->toString());

    $media->updateAttributes($event->attributes);
  }

  /**
   * @throws NotFoundException
   */
  public function handleMediaMetadataWasUpdated(MediaMetadataWasUpdated $event): void {
    $media = $this->repository->loaded($event->id->toString());

    $media->updateMetadata($event->metadata);
  }

  /**
   * @throws NotFoundException
   */
  public function handleMediaPosterWasUpdated(MediaPosterWasUpdated $event): void {
    $this->repository->updatePoster($event->id, $event->poster);
  }

  public function handleMediaWasDeleted(MediaWasDeleted $event): void {
    $mediaId = $event->id->toString();

    try {
      $media = $this->repository->loaded($mediaId);

      if ($event->preserveOnDisk) {
        $media->preserve();
      }

      $this->repository->remove($media);
      $this->resourceRepository->remove($media->getResource());
    } catch (NotFoundException) {
    }
  }

  /**
   * @throws NotFoundException
   */
  public function handleMediaLicenseWasUpdated(MediaLicenseWasUpdated $event): void {
    $media = $this->repository->loaded($event->id->toString());

    $media->setLicense($event->license);
  }

  public function handleUserLicenseWasSynced(UserLicenseWasSynced $event): void {
    $this->repository->replaceLicense($event->id, $event->license);
  }

  private function owner(?ID $userId): ?UserView {
    if ($userId === null) {
      return null;
    }

    return $this->em->getReference(UserView::class, $userId->toString());
  }
}
