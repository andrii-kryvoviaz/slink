<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Ramsey\Uuid\Uuid;
use Slink\Image\Domain\Enum\License;
use Slink\Image\Infrastructure\ReadModel\View\ImageLicenseView;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;

final class ImageLicenseRepository extends AbstractRepository {
  static protected function entityClass(): string {
    return ImageLicenseView::class;
  }

  public function add(ImageLicenseView $license): void {
    $this->getEntityManager()->persist($license);
  }

  public function remove(ImageLicenseView $license): void {
    $this->getEntityManager()->remove($license);
  }

  /**
   * @throws NotFoundException
   * @throws NonUniqueResultException
   */
  public function oneByImageId(string $imageId): ImageLicenseView {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(ImageLicenseView::class, 'license')
      ->select('license')
      ->where('IDENTITY(license.image) = :imageId')
      ->setParameter('imageId', $imageId);

    return $this->oneOrException($qb);
  }

  public function findByImageId(string $imageId): ?ImageLicenseView {
    try {
      return $this->oneByImageId($imageId);
    } catch (NotFoundException|NonUniqueResultException) {
      return null;
    }
  }

  public function replaceByUserId(ID $userId, License $license): void {
    $this->getEntityManager()->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($userId, $license): void {
      $this->createQueryBuilder('license')
        ->update()
        ->set('license.license', ':license')
        ->where(\sprintf('license.image IN (SELECT resource.uuid FROM %s resource WHERE resource.user = :userId)', ResourceView::class))
        ->setParameter('license', $license)
        ->setParameter('userId', $userId->toString())
        ->getQuery()
        ->execute();

      foreach ($this->findUnlicensedImageIds($userId) as $imageId) {
        /** @var ImageView $image */
        $image = $entityManager->getReference(ImageView::class, $imageId);

        $this->add(new ImageLicenseView(Uuid::uuid4()->toString(), $image, $license));
      }
    });
  }

  /**
   * @return list<string>
   */
  private function findUnlicensedImageIds(ID $userId): array {
    /** @var list<string> $ids */
    $ids = $this->getEntityManager()
      ->createQueryBuilder()
      ->select('image.uuid')
      ->from(ImageView::class, 'image')
      ->join('image.resource', 'resource')
      ->leftJoin('image.license', 'license')
      ->where('resource.user = :userId')
      ->andWhere('license.uuid IS NULL')
      ->setParameter('userId', $userId->toString())
      ->getQuery()
      ->getSingleColumnResult();

    return $ids;
  }
}
