<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\ReadModel\Projection;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Slink\Collection\Domain\Repository\CollectionItemRepositoryInterface;
use Slink\Image\Domain\Event\ImageAttributesWasUpdated;
use Slink\Image\Domain\Event\ImageLicenseWasUpdated;
use Slink\Image\Domain\Event\ImageMetadataWasUpdated;
use Slink\Image\Domain\Event\ImageWasCreated;
use Slink\Image\Domain\Event\ImageWasDeleted;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Infrastructure\ReadModel\Repository\ImageLicenseRepository;
use Slink\Image\Infrastructure\ReadModel\View\ImageLicenseView;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\Repository\ResourceRepository;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractProjection;
use Slink\User\Infrastructure\ReadModel\View\UserView;
use Ramsey\Uuid\Uuid;
use Slink\User\Domain\Event\UserLicenseWasSynced;

final class ImageProjection extends AbstractProjection {
  public function __construct(
    private readonly ImageRepositoryInterface $repository,
    private readonly ImageLicenseRepository $licenseRepository,
    private readonly CollectionItemRepositoryInterface $collectionItemRepository,
    private readonly EntityManagerInterface $em,
    private readonly ResourceRepository $resourceRepository,
  ) {
  }

  /**
   * @param ImageWasCreated $event
   * @return void
   */
  public function handleImageWasCreated(ImageWasCreated $event): void {
    $resource = new ResourceView(
      $event->id->toString(),
      ResourceType::Image,
      $this->owner($event->userId),
      $event->attributes->getViews() ?? 0,
      $event->attributes->getCreatedAt(),
    );
    $image = new ImageView($event->id->toString(), $resource, $event->attributes, $event->metadata);

    $this->resourceRepository->add($resource);
    $this->repository->add($image);

    if ($event->license !== null) {
      $imageLicense = new ImageLicenseView(
        Uuid::uuid4()->toString(),
        $image,
        $event->license
      );
      $this->licenseRepository->add($imageLicense);
    }
  }

  /**
   * @throws NotFoundException
   * @throws NonUniqueResultException
   */
  public function handleImageAttributesWasUpdated(ImageAttributesWasUpdated $event): void {
    $image = $this->repository->oneById($event->id->toString());

    $image->updateAttributes($event->attributes);
  }

  /**
   * @throws NotFoundException
   * @throws NonUniqueResultException
   */
  public function handleImageMetadataWasUpdated(ImageMetadataWasUpdated $event): void {
    $image = $this->repository->oneById($event->id->toString());

    $image->updateMetadata($event->metadata);
  }

  public function handleImageWasDeleted(ImageWasDeleted $event): void {
    $imageId = $event->id->toString();

    $this->collectionItemRepository->removeByItemId($imageId);

    try {
      $image = $this->repository->oneById($imageId);
      $this->repository->remove($image);
      $this->resourceRepository->remove($image->getResource());
    } catch (NotFoundException) {
    }
  }

  public function handleImageLicenseWasUpdated(ImageLicenseWasUpdated $event): void {
    $imageId = $event->id->toString();
    $image = $this->repository->oneById($imageId);
    $existingLicense = $this->licenseRepository->findByImageId($imageId);

    if ($event->license === null) {
      if ($existingLicense) {
        $this->licenseRepository->remove($existingLicense);
      }
      return;
    }

    if ($existingLicense) {
      $existingLicense->setLicense($event->license);
    } else {
      $licenseView = new ImageLicenseView(
        Uuid::uuid4()->toString(),
        $image,
        $event->license
      );
      $this->licenseRepository->add($licenseView);
    }
  }

  public function handleUserLicenseWasSynced(UserLicenseWasSynced $event): void {
    $this->licenseRepository->replaceByUserId($event->id, $event->license);
  }

  private function owner(?ID $userId): ?UserView {
    if ($userId === null) {
      return null;
    }

    return $this->em->getReference(UserView::class, $userId->toString());
  }
}
