<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Service;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Exception\FeedAccessDeniedException;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class Arrangement {
  public function __construct(
    private CollectionRepositoryInterface $collections,
    private EntityManagerInterface $entityManager,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  /**
   * @throws FeedAccessDeniedException
   * @throws NotFoundException
   */
  public function open(Feed $feed): CollectionView {
    $root = $feed->rootFeed();

    if (!$this->access->isGranted(FeedAccess::Arrange, new FeedAccessContext($root))) {
      throw new FeedAccessDeniedException();
    }

    return $this->collections->oneById($root->getUuid());
  }

  /**
   * @param Closure(): void $write
   * @throws OptimisticLockException
   */
  public function write(CollectionView $collection, Closure $write): void {
    $this->entityManager->wrapInTransaction(function () use ($collection, $write): void {
      $collection->touch();
      $this->entityManager->flush();
      $write();
    });
  }
}
