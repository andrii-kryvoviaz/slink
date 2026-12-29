<?php

declare(strict_types=1);

namespace Slink\Comment\Application\Query\GetCommentsByResource;

use Slink\Comment\Domain\Repository\CommentRepositoryInterface;
use Slink\Resource\Application\Guard\Capability;
use Slink\Resource\Domain\Commentable;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetCommentsByResourceHandler implements QueryHandlerInterface {
  public function __construct(
    private CommentRepositoryInterface $commentRepository,
    private AuthorizationCheckerInterface $access,
    private Capability $capability,
  ) {
  }

  public function __invoke(GetCommentsByResourceQuery $query): Collection {
    $resourceId = $query->getResourceId();
    $resource = $this->capability->ensure($resourceId, Commentable::class);

    if (!$this->access->isGranted(ResourceAccess::View, $resource->toResource())) {
      throw new NotFoundException();
    }

    $paginator = $this->commentRepository->findByResourceId(
      $resourceId,
      $query->getPage(),
      $query->getLimit(),
    );

    $comments = iterator_to_array($paginator);
    $total = $paginator->count();

    $items = array_map(fn($comment) => Item::fromEntity($comment), $comments);

    return new Collection(
      $query->getPage(),
      $query->getLimit(),
      $total,
      $items,
    );
  }
}
