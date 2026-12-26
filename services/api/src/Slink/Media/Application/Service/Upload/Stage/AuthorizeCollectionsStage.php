<?php

declare(strict_types=1);

namespace Slink\Media\Application\Service\Upload\Stage;

use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Collection\Domain\Repository\CollectionStoreRepositoryInterface;
use Slink\Feed\Domain\Enum\FeedAccess;
use Slink\Feed\Domain\Repository\FeedRepositoryInterface;
use Slink\Feed\Domain\ValueObject\FeedAccessContext;
use Slink\Media\Application\Service\Upload\UploadContext;
use Slink\Media\Application\Service\Upload\UploadPhase;
use Slink\Media\Application\Service\Upload\UploadStageInterface;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

#[AsTaggedItem(priority: UploadPhase::Prepare->value)]
final readonly class AuthorizeCollectionsStage implements UploadStageInterface {
  public function __construct(
    private CollectionStoreRepositoryInterface $collectionStore,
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

    $collections = [];

    foreach (\array_unique($context->collectionIds()) as $collectionId) {
      $collection = $this->collectionStore->get(ID::fromString($collectionId));
      $feed = $this->feeds->oneById($collectionId);

      if (!$this->access->isGranted(FeedAccess::Add, new FeedAccessContext($feed))) {
        throw new CollectionAccessDeniedException();
      }

      $collections[] = $collection;
    }

    return $context->withCollections($collections);
  }
}
