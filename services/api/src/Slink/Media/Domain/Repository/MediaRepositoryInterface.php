<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Repository;

use Doctrine\ORM\Tools\Pagination\Paginator;
use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\Filter\MediaListFilter;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;

interface MediaRepositoryInterface {
  public function add(MediaView $media): void;

  public function remove(MediaView $media): void;

  public function flush(): void;

  /**
   * @throws NotFoundException
   */
  public function oneById(string $id): MediaView;

  /**
   * @throws NotFoundException
   */
  public function loaded(string $id): MediaView;

  /**
   * @param list<string> $ids
   * @return list<MediaView>
   */
  public function findByIds(array $ids): array;

  /**
   * @return list<MediaView>
   */
  public function findByUserId(ID $userId): array;

  public function findBySha1Hash(string $sha1Hash, ?ID $userId = null): ?MediaView;

  /**
   * @return MediaView[]
   */
  public function findWithoutSha1Hash(): array;

  /**
   * @return Paginator<MediaView>
   */
  public function findByFilter(MediaListFilter $filter): Paginator;

  public function countByFilter(MediaListFilter $filter): int;

  public function replaceLicense(ID $userId, License $license): void;

  /**
   * @throws NotFoundException
   */
  public function updatePoster(ID $id, Poster $poster): void;
}
