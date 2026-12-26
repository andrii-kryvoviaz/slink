<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Repository;

use Slink\Media\Domain\Enum\License;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;

interface MediaRepositoryInterface {
  public function add(MediaView $media): void;

  public function remove(MediaView $media): void;

  /**
   * @throws NotFoundException
   */
  public function oneById(string $id): MediaView;

  /**
   * @param list<string> $ids
   * @return list<MediaView>
   */
  public function findByIds(array $ids): array;

  /**
   * @return list<MediaView>
   */
  public function findByUserId(ID $userId): array;

  public function replaceLicense(ID $userId, License $license): void;
}
