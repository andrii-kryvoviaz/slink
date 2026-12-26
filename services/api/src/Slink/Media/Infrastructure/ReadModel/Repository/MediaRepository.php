<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\QueryBuilder;
use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;

final class MediaRepository extends AbstractRepository implements MediaRepositoryInterface {
  static protected function entityClass(): string {
    return MediaView::class;
  }

  public function add(MediaView $media): void {
    $this->getEntityManager()->persist($media);
  }

  public function remove(MediaView $media): void {
    $this->getEntityManager()->remove($media);
  }

  public function findByUserId(ID $userId): array {
    return $this->loadingQuery()
      ->andWhere('resource.user = :userId')
      ->setParameter('userId', $userId->toString())
      ->orderBy('resource.createdAt', 'DESC')
      ->getQuery()
      ->getResult();
  }

  public function oneById(string $id): MediaView {
    $media = $this->loadingQuery()
      ->andWhere('media.uuid = :id')
      ->setParameter('id', $id)
      ->getQuery()
      ->getOneOrNullResult();

    if ($media === null) {
      throw new NotFoundException();
    }

    return $media;
  }

  public function findByIds(array $ids): array {
    if ($ids === []) {
      return [];
    }

    return $this->loadingQuery()
      ->andWhere('media.uuid IN (:ids)')
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getResult();
  }

  public function replaceLicense(ID $userId, License $license): void {
    $this->createQueryBuilder('media')
      ->update()
      ->set('media.license', ':license')
      ->where(\sprintf('media.uuid IN (SELECT resource.uuid FROM %s resource WHERE resource.user = :userId)', ResourceView::class))
      ->setParameter('license', $license->value)
      ->setParameter('userId', $userId->toString())
      ->getQuery()
      ->execute();
  }

  private function loadingQuery(): QueryBuilder {
    return $this->getEntityManager()
      ->createQueryBuilder()
      ->from(MediaView::class, 'media')
      ->select('media', 'resource', 'user', 'tag')
      ->join('media.resource', 'resource')
      ->leftJoin('resource.user', 'user')
      ->leftJoin('resource.tags', 'tag');
  }
}
