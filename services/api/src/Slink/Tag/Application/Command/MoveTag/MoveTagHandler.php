<?php

declare(strict_types=1);

namespace Slink\Tag\Application\Command\MoveTag;

use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Domain\Enum\TagAccess;
use Slink\Tag\Domain\Exception\TagAccessDeniedException;
use Slink\Tag\Domain\Repository\TagRepositoryInterface;
use Slink\Tag\Domain\Repository\TagStoreRepositoryInterface;
use Slink\Tag\Domain\Specification\TagDuplicateSpecificationInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class MoveTagHandler implements CommandHandlerInterface {
  public function __construct(
    private TagStoreRepositoryInterface        $tagStore,
    private TagDuplicateSpecificationInterface $duplicateSpecification,
    private TagRepositoryInterface             $tagRepository,
    private AuthorizationCheckerInterface      $access,
  ) {
  }

  public function __invoke(MoveTagCommand $command, string $userId): void {
    $tagId = ID::fromString($command->getId());
    $userId = ID::fromString($userId);
    $parentId = ID::fromUnknown($command->getNewParentId());

    $tag = $this->tagStore->get($tagId);

    if (!$this->access->isGranted(TagAccess::Edit, $tag)) {
      throw new TagAccessDeniedException();
    }

    $parent = $this->tagRepository->parent($parentId);

    $this->duplicateSpecification->ensureUnique($tag->getName(), $userId, $parentId);

    $tag->move($parent);
    $this->tagStore->store($tag);
  }
}
