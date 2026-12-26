<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service;

use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class Visibility implements VisibilityInterface {
  public function __construct(
    private EntityManagerInterface $entityManager,
  ) {
  }

  public function isPublic(ID $resource): bool {
    $query = $this->entityManager->createQuery(\sprintf(
      'SELECT COUNT(resource.uuid) FROM %s resource WHERE resource.uuid = :uuid AND %s',
      ResourceView::class,
      $this->listed('resource'),
    ));

    return (int) $query->setParameter('uuid', $resource->toString())->getSingleScalarResult() > 0;
  }

  public function listed(string $resource): string {
    return \sprintf(
      'EXISTS (SELECT listed.uuid FROM %s listed WHERE listed.uuid = %s.uuid AND listed.attributes.isPublic = true)',
      ImageView::class,
      $resource,
    );
  }

  public function toggled(array $changes): bool {
    return isset($changes['attributes.isPublic']);
  }

  public function withdraw(ID $resource): bool {
    $connection = $this->entityManager->getConnection();

    $claimed = $connection->update(
      $connection->quoteIdentifier('image'),
      ['is_public' => false],
      ['uuid' => $resource->toString(), 'is_public' => true],
      ['is_public' => ParameterType::BOOLEAN],
    );

    return (int) $claimed > 0;
  }
}
