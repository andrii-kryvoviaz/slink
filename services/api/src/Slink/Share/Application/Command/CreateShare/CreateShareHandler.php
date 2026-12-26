<?php

declare(strict_types=1);

namespace Slink\Share\Application\Command\CreateShare;

use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Domain\Shareable;
use Slink\Resource\Infrastructure\Service\ResourceAdapterLocator;
use Slink\Share\Application\Service\ShareAdapterLocator;
use Slink\Share\Domain\Enum\ShareAccess;
use Slink\Share\Domain\Repository\ShareStoreRepositoryInterface;
use Slink\Share\Domain\Service\ShareServiceInterface;
use Slink\Share\Domain\Share;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class CreateShareHandler implements CommandHandlerInterface {
  public function __construct(
    private ShareStoreRepositoryInterface $shareStore,
    private ShareServiceInterface $shareService,
    private AuthorizationCheckerInterface $access,
    private ShareAdapterLocator $adapters,
    private ResourceAdapterLocator $resources,
    private ResourceRepositoryInterface $resourceRepository,
  ) {
  }

  public function __invoke(CreateShareCommand $command): CreateShareResult {
    $params = $command->getParams();
    $resourceId = $params->getResourceId();
    $resource = $this->resourceRepository->findById($resourceId->toString());

    if ($resource === null) {
      throw new NotFoundException();
    }

    $type = $resource->getType();
    $adapter = $this->adapters->find($type);

    if ($adapter === null || !$this->resources->supports($type, Shareable::class)) {
      throw new NotFoundException();
    }

    if (!$this->access->isGranted(ShareAccess::Create, $resourceId)) {
      throw new NotFoundException();
    }

    $context = $this->shareService->buildContext();
    $targetPath = $params->getTargetPath() ?? $adapter->targetPath($resourceId->toString());

    $share = $this->shareStore->findByTargetPath($targetPath);

    if ($share === null) {
      $share = Share::create(
        ID::generate(),
        $resourceId,
        $type,
        $targetPath,
        DateTime::now(),
        $context,
        $adapter->autoPublish(),
      );

      $this->shareStore->store($share);
      return CreateShareResult::created($share);
    }

    $candidateShortCode = $context->getShortCode();

    $share->addShortUrl($context->getShortUrlId(), $candidateShortCode);

    if ($candidateShortCode !== null && $share->hasStaleShortCode(strlen($candidateShortCode))) {
      $share->regenerateShortUrl($candidateShortCode);
    }

    if ($adapter->autoPublish()) {
      $share->publish();
    }

    $this->shareStore->store($share);

    return CreateShareResult::existing($share);
  }
}
