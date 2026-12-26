<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload\Stage;

use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\Exception\NotFoundException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[AsTaggedItem(priority: UploadPhase::Prepare->value)]
final readonly class AuthorizeCollectionsStage implements UploadStageInterface {
  public function __construct(
    private FeedRepositoryInterface $feeds,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function appliesTo(ResourceType $type): bool {
    return true;
  }

  public function process(UploadContext $context): UploadContext {
    if ($context->collectionIds() === [] || $context->userId() === null) {
      return $context;
    }

    $ids = \array_values(\array_unique($context->collectionIds()));
    $collections = $this->feeds->collections($ids);

    if (\count($collections) !== \count($ids)) {
      throw new NotFoundException();
    }

    foreach ($collections as $collection) {
      if (!$this->access->isGranted(FeedAccess::Add, new FeedAccessContext($collection))) {
        throw new CollectionAccessDeniedException();
      }
    }

    return $context->withCollections($collections);
  }
}
