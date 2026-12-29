<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\ReadModel\Repository;

use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;

final class FeedRepository extends AbstractRepository implements FeedRepositoryInterface {
  static protected function entityClass(): string {
    return Feed::class;
  }

  public function add(Feed $feed): void {
    $this->getEntityManager()->persist($feed);
  }

  public function remove(Feed $feed): void {
    $this->getEntityManager()->remove($feed);
  }

  public function oneById(string $id): Feed {
    if ($id === FeedType::Explore->value) {
      return $this->explore();
    }

    return $this->oneOrException(
      $this->createQueryBuilder('f')
        ->where('f.uuid = :id')
        ->setParameter('id', $id),
    );
  }

  public function findById(string $id): ?Feed {
    $feed = $this->find($id);

    return $feed instanceof Feed ? $feed : null;
  }

  public function collections(array $ids): array {
    if ($ids === []) {
      return [];
    }

    /** @var list<Feed> $feeds */
    $feeds = $this->findBy(['uuid' => array_values(array_unique($ids)), 'type' => FeedType::Collection]);

    return array_combine(array_map(static fn (Feed $feed): string => $feed->getUuid(), $feeds), $feeds);
  }

  public function explore(): Feed {
    return $this->oneOrException(
      $this->createQueryBuilder('f')
        ->where('f.type = :type')
        ->setParameter('type', FeedType::Explore),
    );
  }
}
