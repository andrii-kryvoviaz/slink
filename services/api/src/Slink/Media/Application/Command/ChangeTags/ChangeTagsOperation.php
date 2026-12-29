<?php

declare(strict_types=1);

namespace Slink\Media\Application\Command\ChangeTags;

use Slink\Media\Application\Batch\BatchCommandInterface;
use Slink\Media\Application\Batch\BatchOperationInterface;
use Slink\Media\Application\Batch\RefusedException;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Domain\Enum\TagAccess;
use Slink\Tag\Domain\Repository\TagRepositoryInterface;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * @implements BatchOperationInterface<ChangeTagsCommand>
 */
#[AsTaggedItem(index: ChangeTagsCommand::class)]
final readonly class ChangeTagsOperation implements BatchOperationInterface {
  public function __construct(
    private TagRepositoryInterface $tags,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function access(): ResourceAccess {
    return ResourceAccess::Edit;
  }

  public function apply(array $media, BatchCommandInterface $command): void {
    $usable = $this->usable([...$command->remove(), ...$command->add()]);

    if (array_diff($command->add(), $usable) !== []) {
      throw new RefusedException(new NotFoundException());
    }

    $removed = array_map(ID::fromString(...), array_values(array_intersect($command->remove(), $usable)));
    $added = array_map(ID::fromString(...), $command->add());

    foreach ($media as $item) {
      $item->changeTags($removed, $added);
    }
  }

  /**
   * @param list<string> $ids
   * @return list<string>
   */
  private function usable(array $ids): array {
    $tags = array_filter(
      $this->tags->findByIds($ids),
      fn (TagView $tag): bool => $this->access->isGranted(TagAccess::Use, $tag),
    );

    return array_values(array_map(static fn (TagView $tag): string => $tag->getUuid(), $tags));
  }
}
