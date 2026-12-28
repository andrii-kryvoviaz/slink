<?php

declare(strict_types=1);

namespace Slink\Share\Application\Command\CreateShare;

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
  ) {
  }

  public function __invoke(CreateShareCommand $command): CreateShareResult {
    $params = $command->getParams();
    $shareable = $params->getShareable();

    if (!$this->access->isGranted(ShareAccess::Create, $shareable)) {
      throw new NotFoundException();
    }

    $context = $this->shareService->buildContext($shareable);

    $share = $this->shareStore->findByTargetPath($params->getTargetPath());

    if ($share === null) {
      $share = Share::create(
        ID::generate(),
        $shareable,
        $params->getTargetPath(),
        DateTime::now(),
        $context,
      );

      $this->shareStore->store($share);
      return CreateShareResult::created($share);
    }

    $candidateShortCode = $context->getShortCode();

    $share->addShortUrl($context->getShortUrlId(), $candidateShortCode);

    if ($candidateShortCode !== null && $share->hasStaleShortCode(strlen($candidateShortCode))) {
      $share->regenerateShortUrl($candidateShortCode);
    }

    if ($shareable->getShareableType()->autoPublishOnCreate()) {
      $share->publish();
    }

    $this->shareStore->store($share);

    return CreateShareResult::existing($share);
  }
}
