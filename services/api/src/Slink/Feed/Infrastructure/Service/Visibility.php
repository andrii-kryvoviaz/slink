<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\Service;

use Doctrine\ORM\EntityManagerInterface;
use Slink\Feed\Infrastructure\ReadModel\Repository\Listed;
use Slink\Feed\Infrastructure\ReadModel\Repository\Present;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class Visibility implements VisibilityInterface {
  use Listed;
  use Present;

  public function __construct(
    private EntityManagerInterface $entityManager,
  ) {
  }

  public function isPublic(ID $resource): bool {
    return $this->among([$resource->toString()]) !== [];
  }

  public function among(array $ids): array {
    if ($ids === []) {
      return [];
    }

    $query = $this->entityManager->createQuery(\sprintf(
      'SELECT resource.uuid FROM %s resource LEFT JOIN resource.user owner WHERE resource.uuid IN (:ids) AND %s AND %s',
      ResourceView::class,
      $this->listed('resource'),
      $this->present('owner'),
    ));

    return \array_values(\array_map(
      static fn (mixed $id): string => (string) $id,
      $query->setParameter('ids', $ids)->getSingleColumnResult(),
    ));
  }
}
