<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepositoryInterface;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;

interface ImageRepositoryInterface extends ServiceEntityRepositoryInterface {
  /**
   * @throws NotFoundException
   * @throws NonUniqueResultException
   */
  public function oneById(string $id): MediaView;

  /**
   * @param string $fileName
   * @return MediaView
   */
  public function oneByFileName(string $fileName): MediaView;

  /**
   * @param string $sha1Hash
   * @param ID|null $userId
   * @return MediaView|null
   */
  public function findBySha1Hash(string $sha1Hash, ?ID $userId = null): ?MediaView;

  /**
   * @return MediaView[]
   */
  public function findImagesWithoutSha1Hash(): array;

  /**
   * @param ImageListFilter $imageListFilter
   * @return Paginator<MediaView>
   */
  public function geImageList(ImageListFilter $imageListFilter): Paginator;

  public function countImageList(ImageListFilter $imageListFilter): int;

  public function existsByFilter(ImageListFilter $imageListFilter): bool;

  /**
   * @param list<string> $ids
   * @return MediaView[]
   */
  public function findByIds(array $ids): array;
}